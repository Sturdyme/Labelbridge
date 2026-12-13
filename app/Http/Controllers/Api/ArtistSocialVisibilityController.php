<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArtistSocialVisibilitySubscription;
use App\Services\PaystackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ArtistSocialVisibilityController extends Controller
{
    public function __construct(
        private PaystackService $paystack
    ) {}

    /**
     * Initialize the annual social visibility subscription.
     */
    public function initialize(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'Only artists can purchase social visibility.',
            ], 403);
        }

        $profile = $user->artistProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Please create your artist profile first.',
            ], 404);
        }

        // Prevent purchasing another subscription while the current one is active.
        if (
            $profile->social_visibility_expires_at &&
            $profile->social_visibility_expires_at->isFuture()
        ) {
            return response()->json([
                'message' => 'Your social visibility subscription is still active.',
                'is_active' => true,
                'expires_at' => $profile->social_visibility_expires_at,
            ], 422);
        }

        $amount = (int) config('social_visibility.amount_kobo', 700000);
        $duration = (int) config('social_visibility.duration_months', 12);

        $reference = 'ASV-'.strtoupper(Str::random(24));

        $subscription = ArtistSocialVisibilitySubscription::create([
            'artist_profile_id' => $profile->id,
            'reference' => $reference,
            'amount_kobo' => $amount,
            'duration_months' => $duration,
            'status' => 'pending',
        ]);

        try {
            $payment = $this->paystack->initializeTransaction(
                $user->email,
                $amount,
                $reference,
                [
                    'purpose' => 'artist_social_visibility',
                    'subscription_id' => $subscription->id,
                    'artist_profile_id' => $profile->id,
                    'duration_months' => $duration,
                ],
                config('services.paystack.social_visibility_callback_url')
            );

            return response()->json([
                'message' => 'Social visibility payment initialized successfully.',
                'authorization_url' => $payment['authorization_url'],
                'access_code' => $payment['access_code'] ?? null,
                'reference' => $reference,
                'amount_kobo' => $amount,
                'amount_naira' => $amount / 100,
                'duration_months' => $duration,
            ]);
        } catch (Throwable $e) {
            $subscription->update([
                'status' => 'failed',
            ]);

            report($e);

            return response()->json([
                'message' => 'Unable to initialize your payment. Please try again.',
            ], 502);
        }
    }

    /**
     * Verify a Paystack transaction and activate or extend visibility.
     */
    public function verify(Request $request)
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();

        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'Only artists can verify social visibility payments.',
            ], 403);
        }

        $profile = $user->artistProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Artist profile not found.',
            ], 404);
        }

        // Ensure the payment belongs to the authenticated artist.
        $subscription = ArtistSocialVisibilitySubscription::where(
            'reference',
            $validated['reference']
        )
            ->where('artist_profile_id', $profile->id)
            ->first();

        if (! $subscription) {
            return response()->json([
                'message' => 'Subscription payment not found.',
            ], 404);
        }

        // Idempotency: do not activate the same payment twice.
        if ($subscription->status === 'paid') {
            return response()->json([
                'message' => 'This subscription payment has already been verified.',
                'subscription' => $this->subscriptionStatus($profile->fresh()),
            ]);
        }

        if ($subscription->status !== 'pending') {
            return response()->json([
                'message' => 'This subscription payment is not pending.',
            ], 422);
        }

        // Verify the transaction directly with Paystack.
        try {
            $payment = $this->paystack->verifyTransaction(
                $subscription->reference
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Unable to verify payment with Paystack. Please try again.',
            ], 502);
        }

        // Confirm the transaction details before activating the subscription.
        $validPayment =
            ($payment['status'] ?? null) === 'success'
            && (int) ($payment['amount'] ?? 0) === (int) $subscription->amount_kobo
            && strtoupper($payment['currency'] ?? '') === 'NGN'
            && ($payment['reference'] ?? null) === $subscription->reference
            && ! empty($payment['id']);

        if (! $validPayment) {
            return response()->json([
                'message' => 'Payment could not be confirmed. Please contact support if you were charged.',
            ], 422);
        }

        try {
            $result = DB::transaction(function () use ($subscription, $payment) {

                // Lock the subscription to prevent concurrent activation.
                $lockedSubscription = ArtistSocialVisibilitySubscription::whereKey(
                    $subscription->id
                )
                    ->lockForUpdate()
                    ->firstOrFail();

                // Lock the artist profile before extending its expiry date.
                $lockedProfile = $lockedSubscription->artistProfile()
                    ->lockForUpdate()
                    ->firstOrFail();

                // Another verification request may have completed first.
                if ($lockedSubscription->status === 'paid') {
                    return [
                        'profile' => $lockedProfile,
                        'already_paid' => true,
                    ];
                }

                if ($lockedSubscription->status !== 'pending') {
                    throw new RuntimeException(
                        'This subscription payment is no longer pending.'
                    );
                }

                // If the current subscription is still active,
                // extend from its existing expiry date.
                // Otherwise, start a new 12-month period from today.
                $currentExpiry = $lockedProfile->social_visibility_expires_at;

                $startDate = $currentExpiry && $currentExpiry->isFuture()
                    ? $currentExpiry
                    : now();

                $newExpiry = $startDate->copy()->addMonths(
                    $lockedSubscription->duration_months
                );

                // Activate or extend the artist's social visibility.
                $lockedProfile->update([
                    'social_visibility_expires_at' => $newExpiry,
                ]);

                // Mark this payment as successfully processed.
                $lockedSubscription->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'provider_transaction_id' => (string) $payment['id'],
                ]);

                return [
                    'profile' => $lockedProfile->fresh(),
                    'already_paid' => false,
                ];
            });

            return response()->json([
                'message' => $result['already_paid']
                    ? 'This subscription payment has already been verified.'
                    : 'Your social visibility subscription is now active.',

                'subscription' => $this->subscriptionStatus(
                    $result['profile']
                ),
            ]);

        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Payment was received, but subscription activation needs attention. Please contact support.',
            ], 500);
        }
    }

    /**
     * Return the current artist's subscription status.
     */
    public function status(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'Only artists can access this subscription status.',
            ], 403);
        }

        $profile = $user->artistProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Artist profile not found.',
            ], 404);
        }

        return response()->json([
            'subscription' => $this->subscriptionStatus($profile),
        ]);
    }

    /**
     * Build the subscription status response.
     */
    private function subscriptionStatus($profile): array
    {
        $expiry = $profile->social_visibility_expires_at;

        $active = $expiry !== null && $expiry->isFuture();

        return [
            'is_active' => $active,

            'status' => $active
                ? 'active'
                : ($expiry ? 'expired' : 'not_subscribed'),

            'expires_at' => $expiry?->toISOString(),

            'days_remaining' => $active
                ? (int) ceil(
                    now()->floatDiffInSeconds($expiry) / 86400
                )
                : 0,

            'amount_naira' => (int) config(
                'social_visibility.amount_kobo',
                700000
            ) / 100,

            'duration_months' => (int) config(
                'social_visibility.duration_months',
                12
            ),
        ];
    }
}
