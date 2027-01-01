<?php

namespace App\Http\Controllers;

use App\Jobs\SendNewsletterBulkEmail;
use App\Mail\NewsletterTestEmail;
use App\Mail\NewsletterWelcomeEmail;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterCampaignRecipient;
use App\Models\NewsletterSubscription;
use App\Models\User;
use App\Services\SimpleLogger;
use Illuminate\Bus\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class NewsletterController extends Controller
{
    /**
     * Subscribe to newsletter – with rate limiting.
     */
    public function subscribe(Request $request)
    {
        $throttleKey = 'newsletter_subscribe|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            Log::warning('Newsletter subscribe rate limit exceeded', ['ip' => $request->ip()]);

            return response()->json([
                'success' => false,
                'message' => 'Too many subscription attempts. Please wait a moment.',
            ], 429);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'name' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $subscription = NewsletterSubscription::findOrCreateByEmail(
                $request->email,
                $request->name,
                $request->source ?? 'website'
            );

            try {
                Mail::to($subscription->email)->send(new NewsletterWelcomeEmail($subscription));
            } catch (\Exception $mailError) {
                Log::error('Failed to send welcome email: '.$mailError->getMessage(), [
                    'email' => $subscription->email,
                ]);
            }

            RateLimiter::clear($throttleKey);

            SimpleLogger::users(
                "Newsletter subscription: {$subscription->email}",
                ['email' => $subscription->email, 'source' => $request->source ?? 'website', 'ip' => $request->ip()]
            );

            return response()->json([
                'success' => true,
                'message' => 'Successfully subscribed to the newsletter!',
                'data' => [
                    'email' => $subscription->email,
                    'status' => $subscription->status,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Newsletter subscription failed: '.$e->getMessage(), [
                'email' => $request->email,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to subscribe. Please try again later.',
            ], 500);
        }
    }

    /**
     * Unsubscribe via token.
     */
    public function unsubscribe(Request $request, string $token)
    {
        $throttleKey = 'newsletter_unsubscribe|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many attempts. Please wait a moment.',
            ], 429);
        }

        $subscription = NewsletterSubscription::findByToken($token);

        if (! $subscription) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid unsubscribe token.',
            ], 404);
        }

        if (! $subscription->isSubscribed()) {
            return response()->json([
                'success' => false,
                'message' => 'You are already unsubscribed.',
            ], 400);
        }

        $subscription->unsubscribe();

        RateLimiter::clear($throttleKey);

        SimpleLogger::users(
            "Newsletter unsubscribed: {$subscription->email}",
            ['email' => $subscription->email, 'ip' => $request->ip()]
        );

        return response()->json([
            'success' => true,
            'message' => 'You have been successfully unsubscribed.',
        ]);
    }

    /**
     * Unsubscribe via email.
     */
    public function unsubscribeByEmail(Request $request)
    {
        $throttleKey = 'newsletter_unsubscribe_email|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many attempts. Please wait a moment.',
            ], 429);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:newsletter_subscriptions,email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $subscription = NewsletterSubscription::byEmail($request->email)->first();

        if (! $subscription || ! $subscription->isSubscribed()) {
            return response()->json([
                'success' => false,
                'message' => 'You are not subscribed to our newsletter.',
            ], 400);
        }

        $subscription->unsubscribe();

        RateLimiter::clear($throttleKey);

        SimpleLogger::users(
            "Newsletter unsubscribed (email): {$request->email}",
            ['email' => $request->email, 'ip' => $request->ip()]
        );

        return response()->json([
            'success' => true,
            'message' => 'You have been successfully unsubscribed.',
        ]);
    }

    /**
     * Resubscribe.
     */
    public function resubscribe(Request $request, string $token)
    {
        $throttleKey = 'newsletter_resubscribe|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many attempts. Please wait a moment.',
            ], 429);
        }

        $subscription = NewsletterSubscription::findByToken($token);

        if (! $subscription) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid token.',
            ], 404);
        }

        if ($subscription->isSubscribed()) {
            return response()->json([
                'success' => false,
                'message' => 'You are already subscribed.',
            ], 400);
        }

        $subscription->resubscribe();

        RateLimiter::clear($throttleKey);

        SimpleLogger::users(
            "Newsletter resubscribed: {$subscription->email}",
            ['email' => $subscription->email, 'ip' => $request->ip()]
        );

        return response()->json([
            'success' => true,
            'message' => 'You have been successfully resubscribed.',
        ]);
    }

    /**
     * Get subscription status.
     */
    public function status(Request $request)
    {
        $throttleKey = 'newsletter_status|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 20)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many requests. Please wait a moment.',
            ], 429);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $subscription = NewsletterSubscription::byEmail($request->email)->first();

        return response()->json([
            'success' => true,
            'data' => [
                'email' => $request->email,
                'is_subscribed' => $subscription && $subscription->isSubscribed(),
                'status' => $subscription ? $subscription->status : 'not_found',
            ],
        ]);
    }

    /* ==========================================
     | ADMIN METHODS
     |========================================== */

    /**
     * Admin: List all subscribers.
     * Return type: Response|RedirectResponse to handle unauthorized redirect.
     */
    public function adminIndex(Request $request): Response|RedirectResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.view')) {
            return redirect()->route('unauthorized.access')
                ->with('error', 'You do not have permission to view newsletter subscribers.');
        }

        $query = NewsletterSubscription::query();

        if ($request->input('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('email', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $sortField = $request->input('sort', 'subscribed_at');
        $sortDirection = $request->input('direction', 'desc');
        $query->orderBy($sortField, $sortDirection);

        $subscribers = $query->paginate(15);

        $stats = [
            'total' => NewsletterSubscription::count(),
            'subscribed' => NewsletterSubscription::subscribed()->count(),
            'unsubscribed' => NewsletterSubscription::unsubscribed()->count(),
            'bounced' => NewsletterSubscription::where('status', 'bounced')->count(),
            'today' => NewsletterSubscription::whereDate('subscribed_at', today())->count(),
        ];

        return Inertia::render('Backend/Newsletter/Index', [
            'subscribers' => $subscribers,
            'stats' => $stats,
            'filters' => [
                'status' => $request->input('status', 'all'),
                'search' => $request->input('search', ''),
            ],
            'campaigns' => NewsletterCampaign::with('creator')
                ->orderBy('created_at', 'desc')
                ->paginate(15),
        ]);
    }

    /**
     * Admin: Export subscribers.
     */
    public function adminExport(Request $request): RedirectResponse|SymfonyResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.export')) {
            return redirect()->route('unauthorized.access')
                ->with('error', 'You do not have permission to export newsletter subscribers.');
        }

        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:all,subscribed,unsubscribed,bounced',
            'format' => 'nullable|in:csv,excel',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $query = NewsletterSubscription::query();
        if ($request->input('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        $subscribers = $query->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="newsletter-subscribers-'.date('Y-m-d').'.csv"',
        ];

        $callback = function () use ($subscribers) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID', 'Email', 'Name', 'Status', 'Subscribed At', 'Unsubscribed At', 'Source']);
            foreach ($subscribers as $subscriber) {
                fputcsv($file, [
                    $subscriber->id,
                    $subscriber->email,
                    $subscriber->name ?? '',
                    $subscriber->status,
                    $subscriber->subscribed_at,
                    $subscriber->unsubscribed_at,
                    $subscriber->source ?? '',
                ]);
            }
            fclose($file);
        };

        SimpleLogger::security(
            "Newsletter export by {$user->email}",
            ['user_id' => $user->id, 'count' => $subscribers->count()]
        );

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Admin: Bulk delete subscribers.
     */
    public function adminBulkDelete(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.delete')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:newsletter_subscriptions,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $count = NewsletterSubscription::whereIn('id', $request->ids)->delete();

        SimpleLogger::security(
            "Newsletter bulk delete by {$user->email}",
            ['user_id' => $user->id, 'count' => $count, 'ids' => $request->ids]
        );

        return response()->json([
            'success' => true,
            'message' => "{$count} subscriber(s) deleted successfully.",
            'count' => $count,
        ]);
    }

    /**
     * Admin: Bulk unsubscribe subscribers – FIXED METHOD.
     */
    public function adminBulkUnsubscribe(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.update')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:newsletter_subscriptions,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        // Get the actual models, then loop
        $subscribers = NewsletterSubscription::whereIn('id', $request->ids)
            ->where('status', NewsletterSubscription::STATUS_SUBSCRIBED)
            ->get();

        $count = 0;
        foreach ($subscribers as $subscriber) {
            $subscriber->unsubscribe();
            $count++;
        }

        SimpleLogger::security(
            "Newsletter bulk unsubscribe by {$user->email}",
            ['user_id' => $user->id, 'count' => $count]
        );

        return response()->json([
            'success' => true,
            'message' => "{$count} subscriber(s) unsubscribed successfully.",
            'count' => $count,
        ]);
    }

    /**
     * Admin: Delete single subscriber.
     */
    public function adminDestroy(int $id): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.delete')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $subscriber = NewsletterSubscription::findOrFail($id);
        $subscriber->delete();

        SimpleLogger::security(
            "Newsletter subscriber deleted by {$user->email}",
            ['user_id' => $user->id, 'subscriber_id' => $id]
        );

        return response()->json([
            'success' => true,
            'message' => 'Subscriber deleted successfully.',
        ]);
    }

    /**
     * Admin: Manually add a subscriber.
     */
    public function adminAdd(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.update')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|unique:newsletter_subscriptions,email',
            'name' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $subscriber = NewsletterSubscription::create([
            'email' => $request->email,
            'name' => $request->name,
            'source' => 'manual',
        ]);

        SimpleLogger::security(
            "Newsletter subscriber added manually by {$user->email}",
            ['user_id' => $user->id, 'subscriber_id' => $subscriber->id]
        );

        return response()->json([
            'success' => true,
            'message' => 'Subscriber added successfully.',
            'subscriber' => $subscriber,
        ]);
    }

    /**
     * Admin: Unsubscribe single subscriber.
     */
    public function adminUnsubscribe(int $id): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.update')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $subscriber = NewsletterSubscription::findOrFail($id);

        if (! $subscriber->isSubscribed()) {
            return response()->json([
                'success' => false,
                'message' => 'Subscriber is already unsubscribed.',
            ], 400);
        }

        $subscriber->unsubscribe();

        SimpleLogger::security(
            "Newsletter subscriber unsubscribed by {$user->email}",
            ['user_id' => $user->id, 'subscriber_id' => $id]
        );

        return response()->json([
            'success' => true,
            'message' => 'Subscriber unsubscribed successfully.',
        ]);
    }

    /**
     * Admin: Resubscribe single subscriber.
     */
    public function adminResubscribe(int $id): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.update')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $subscriber = NewsletterSubscription::findOrFail($id);

        if ($subscriber->isSubscribed()) {
            return response()->json([
                'success' => false,
                'message' => 'Subscriber is already subscribed.',
            ], 400);
        }

        $subscriber->resubscribe();

        SimpleLogger::security(
            "Newsletter subscriber resubscribed by {$user->email}",
            ['user_id' => $user->id, 'subscriber_id' => $id]
        );

        return response()->json([
            'success' => true,
            'message' => 'Subscriber resubscribed successfully.',
        ]);
    }

    /**
     * Admin: Send test email.
     */
    public function adminSendTest(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.send')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $throttleKey = 'newsletter_test_email|'.$user->id;
        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many test email requests. Please wait a moment.',
            ], 429);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'subject' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            Mail::to($request->email)->send(new NewsletterTestEmail(
                $request->input('subject') ?? 'Newsletter Test Email'
            ));

            RateLimiter::clear($throttleKey);

            SimpleLogger::security(
                "Newsletter test email sent by {$user->email}",
                ['user_id' => $user->id, 'to' => $request->email]
            );

            return response()->json([
                'success' => true,
                'message' => "Test email sent to {$request->email} successfully.",
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send test email: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to send test email: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Admin: Send bulk email using queue with batch and campaign tracking.
     */
    public function sendBulkEmail(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.send')) {
            return redirect()->back()->with('error', 'Unauthorized');
        }

        $throttleKey = 'newsletter_bulk_email|'.$user->id;
        if (RateLimiter::tooManyAttempts($throttleKey, 2)) {
            return redirect()->back()->with('error', 'Too many bulk email requests. Please wait a moment.');
        }

        $validator = Validator::make($request->all(), [
            'ids' => 'nullable|array',
            'ids.*' => 'integer|exists:newsletter_subscriptions,id',
            'subject' => 'required|string|max:255',
            'content' => 'required|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $query = NewsletterSubscription::query()->where('status', NewsletterSubscription::STATUS_SUBSCRIBED);

        if (is_array($request->input('ids'))) {
            $query->whereIn('id', $request->ids);
        }

        $subscribers = $query->get();

        if ($subscribers->isEmpty()) {
            return redirect()->back()->with('error', 'No active subscribers.');
        }

        // Create campaign
        $campaign = NewsletterCampaign::create([
            'subject' => $request->subject,
            'content' => $request->content,
            // Keep the authored HTML on both columns so the Campaign Manager
            // can show, copy and re-use exactly what was sent.
            'html_content' => $request->content,
            'audience_type' => is_array($request->input('ids'))
                ? NewsletterCampaign::AUDIENCE_SELECTED
                : NewsletterCampaign::AUDIENCE_ALL_ACTIVE,
            'audience_meta' => is_array($request->input('ids')) ? ['ids' => $request->ids] : [],
            'total_subscribers' => $subscribers->count(),
            'created_by' => $user->id,
            'status' => 'pending',
        ]);

        // Build batch jobs
        $jobs = $subscribers->map(fn ($sub) => new SendNewsletterBulkEmail($sub, $campaign));

        $batch = Bus::batch($jobs)
            ->then(function (Batch $batch) use ($campaign) {
                // All jobs completed successfully. Recompute from the ledger so
                // the stored counters match the per-recipient rows exactly.
                $campaign->refresh()->syncCountersFromLedger();

                SimpleLogger::security(
                    'Newsletter campaign completed',
                    ['campaign_id' => $campaign->id]
                );
            })
            ->catch(function (Batch $batch, \Throwable $e) use ($campaign) {
                $campaign->refresh()->syncCountersFromLedger();

                Log::error('Campaign batch failed', [
                    'campaign_id' => $campaign->id,
                    'error' => $e->getMessage(),
                ]);
            })
            ->finally(function (Batch $batch) use ($campaign) {
                $campaign->refresh()->syncCountersFromLedger();
            })
            ->dispatch();

        // Store batch_id and mark as processing
        $campaign->batch_id = $batch->id;
        $campaign->status = 'processing';
        $campaign->started_at = now();
        $campaign->save();

        RateLimiter::clear($throttleKey);

        SimpleLogger::security(
            'Newsletter bulk email dispatched',
            [
                'user_id' => $user->id,
                'campaign_id' => $campaign->id,
                'count' => $subscribers->count(),
            ]
        );

        return back()->with('success', "Campaign started. {$subscribers->count()} emails queued.");
    }

    /**
     * Admin: List all campaigns.
     */
    public function adminCampaigns(Request $request): Response|RedirectResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.view')) {
            return redirect()->route('unauthorized.access')
                ->with('error', 'You do not have permission to view campaigns.');
        }

        $campaigns = NewsletterCampaign::with('creator')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return Inertia::render('Backend/Newsletter/Index', [
            'subscribers' => NewsletterSubscription::query()->paginate(15),
            'stats' => [
                'total' => NewsletterSubscription::count(),
                'subscribed' => NewsletterSubscription::subscribed()->count(),
                'unsubscribed' => NewsletterSubscription::unsubscribed()->count(),
                'bounced' => NewsletterSubscription::where('status', 'bounced')->count(),
                'today' => NewsletterSubscription::whereDate('subscribed_at', today())->count(),
            ],
            'filters' => [
                'status' => 'all',
                'search' => '',
            ],
            'campaigns' => $campaigns,
        ]);
    }

    /**
     * Admin: Get single campaign status (JSON).
     */
    public function adminCampaignStatus(int $id): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.view')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $campaign = NewsletterCampaign::with('creator')->findOrFail($id);

        return response()->json(['campaign' => $campaign]);
    }

    /**
     * Admin: Get recipients (success/failed) for a campaign.
     */
    public function adminCampaignRecipients(int $id): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->hasPermission('newsletter.view')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $campaign = NewsletterCampaign::findOrFail($id);
        $recipients = NewsletterCampaignRecipient::where('newsletter_campaign_id', $id)->get();

        return response()->json([
            'campaign' => $campaign,
            'success' => $recipients->where('status', 'sent')->values(),
            'failed' => $recipients->whereIn('status', ['failed', 'bounced'])->values(),
        ]);
    }
}
