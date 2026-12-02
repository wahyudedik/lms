<?php

namespace App\Providers;

use App\Channels\WebPushChannel;
use App\Models\Assignment;
use App\Models\AuthorizationLog;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGroup;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ForumReply;
use App\Models\ForumThread;
use App\Models\InformationCard;
use App\Models\Material;
use App\Models\MaterialAttendance;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Observers\EnrollmentObserver;
use App\Policies\AssignmentPolicy;
use App\Policies\CertificatePolicy;
use App\Policies\CourseGroupPolicy;
use App\Policies\CoursePolicy;
use App\Policies\EnrollmentPolicy;
use App\Policies\ExamPolicy;
use App\Policies\ForumReplyPolicy;
use App\Policies\ForumThreadPolicy;
use App\Policies\InformationCardPolicy;
use App\Policies\MaterialAttendancePolicy;
use App\Policies\MaterialPolicy;
use App\Policies\QuestionBankPolicy;
use App\Policies\QuestionPolicy;
use App\Policies\SchoolClassPolicy;
use App\Services\MentionParser;
use DateTimeZone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->applyRuntimePreferences();
        $this->ensureValidTimezone();
        $this->registerBladeDirectives();
        $this->configureRateLimiters();

        // Register model observers
        Enrollment::observe(EnrollmentObserver::class);

        // Register custom notification channels
        Notification::extend('push', fn ($app) => $app->make(WebPushChannel::class));
        $this->app->bind(MentionParser::class, MentionParser::class);

        // Register policies
        Gate::policy(Assignment::class, AssignmentPolicy::class);
        Gate::policy(Exam::class, ExamPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(CourseGroup::class, CourseGroupPolicy::class);
        Gate::policy(Material::class, MaterialPolicy::class);
        Gate::policy(MaterialAttendance::class, MaterialAttendancePolicy::class);
        Gate::policy(Question::class, QuestionPolicy::class);
        Gate::policy(Enrollment::class, EnrollmentPolicy::class);
        Gate::policy(Certificate::class, CertificatePolicy::class);
        Gate::policy(QuestionBank::class, QuestionBankPolicy::class);
        Gate::policy(InformationCard::class, InformationCardPolicy::class);
        Gate::policy(ForumThread::class, ForumThreadPolicy::class);
        Gate::policy(ForumReply::class, ForumReplyPolicy::class);
        Gate::policy(SchoolClass::class, SchoolClassPolicy::class);

        // Log all authorization checks to authorization_logs table
        Gate::after(function ($user, $ability, $result, $arguments) {
            // $result is null when no policy handled the check — skip those
            if ($result === null) {
                return;
            }

            try {
                $resource = $arguments[0] ?? null;
                $resourceType = is_object($resource) ? get_class($resource) : (is_string($resource) ? $resource : 'unknown');
                $resourceId = (is_object($resource) && isset($resource->id)) ? $resource->id : null;

                AuthorizationLog::log(
                    userId: $user?->id,
                    resourceType: $resourceType,
                    resourceId: $resourceId,
                    action: $ability,
                    ability: $ability,
                    result: $result ? 'allowed' : 'denied',
                    reason: $result ? null : "Policy denied: {$ability}",
                    metadata: [
                        'route' => request()->route()?->getName(),
                        'method' => request()->method(),
                        'url' => request()->url(),
                    ]
                );
            } catch (\Throwable $e) {
                // Never let logging break the request
            }
        });
    }

    /**
     * Normalize and apply the configured timezone even if the .env value uses different casing.
     */
    protected function ensureValidTimezone(): void
    {
        $timezone = config('app.timezone');

        if (! $timezone) {
            return;
        }

        try {
            new DateTimeZone($timezone);
            date_default_timezone_set($timezone);

            return;
        } catch (\Exception $e) {
            $normalized = $this->normalizeTimezone($timezone);

            try {
                new DateTimeZone($normalized);
                config(['app.timezone' => $normalized]);
                date_default_timezone_set($normalized);
            } catch (\Exception $inner) {
                config(['app.timezone' => 'UTC']);
                date_default_timezone_set('UTC');
            }
        }
    }

    /**
     * Attempt to correct casing/format issues for timezone strings.
     */
    protected function normalizeTimezone(string $timezone): string
    {
        $segments = explode('/', str_replace(' ', '', $timezone));

        $segments = array_map(function ($segment) {
            $segment = str_replace(['-', '_'], ' ', strtolower($segment));

            return str_replace(' ', '_', ucwords($segment));
        }, $segments);

        return implode('/', $segments);
    }

    /**
     * Apply timezone and locale preferences stored in settings.
     */
    protected function applyRuntimePreferences(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }

            $timezone = Setting::get('app_timezone');
            $locale = Setting::get('app_locale');

            if ($timezone) {
                config(['app.timezone' => $timezone]);
            }

            if ($locale) {
                config(['app.locale' => $locale]);
                App::setLocale($locale);
            }
        } catch (\Throwable $e) {
            // Database is not available or table does not exist (e.g., during migrations or deployment)
        }
    }

    /**
     * Register custom Blade directives for role-aware routing.
     */
    protected function registerBladeDirectives(): void
    {
        // @roleRoute('courses.index') - generates route with user's role prefix
        \Illuminate\Support\Facades\Blade::directive('roleRoute', function ($expression) {
            return "<?php echo route(auth()->user()->getRolePrefix() . '.' . {$expression}); ?>";
        });
    }

    /**
     * Register the named rate limiters used by the application.
     *
     * The "login" limiter replaces the old `throttle:10,1` middleware on
     * POST /login, which used a single host|ip bucket that was never reset
     * on a successful login (a lab full of students behind one NAT/proxy
     * would exhaust the quota in seconds -> HTTP 429). Instead we enforce:
     *
     *  - 5 attempts / minute per email + IP (per student account)
     *  - 120 failed attempts / minute per IP (anti brute-force)
     *
     * The per-IP limit deliberately only counts FAILED logins (`after`): a
     * lab of 60 computers that share one public IP (NAT/proxy) must be able
     * to log in at the same time without tripping the limiter, while a real
     * brute-force burst still gets throttled.
     *
     * Both limits answer with a friendly redirect (withErrors) instead of
     * aborting with a 429 error page.
     */
    protected function configureRateLimiters(): void
    {
        // Anti-cheat tracking: one INDEPENDENT bucket per endpoint, per user.
        //
        // Previously the routes used positional `throttle:60,1,exam-anticheat`,
        // i.e. a single 60/min bucket shared by all six tracking endpoints.
        // A burst on track-key-block (keydown spam) and track-window-blur
        // (alt-tab) therefore exhausted the shared quota and the next calls
        // returned HTTP 429, which the exam page interpreted as a violation.
        //
        // The key includes the route name so each endpoint gets its own bucket;
        // the limit is raised to 120/min. The response is JSON (never an HTML
        // redirect) so the frontend can tell throttling apart from a violation.
        RateLimiter::for('exam-anticheat', function (Request $request) {
            $key = ($request->user()?->id ?? $request->ip()) . '|' . $request->route()?->getName();

            return Limit::perMinute(120)
                ->by($key)
                ->response(fn () => response()->json([
                    'success' => false,
                    'message' => 'Terlalu banyak permintaan pelacakan. Silakan tunggu sebentar.',
                    'throttled' => true,
                ], 429));
        });

        RateLimiter::for('login', function (Request $request): array {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)
                    ->by($email . '|' . $request->ip())
                    ->response(fn (Request $request, array $headers = []) => $this->loginThrottleResponse($request, $headers)),
                // 120/menit per IP: ruang lab 87 PC di belakang 1 IP NAT; hanya menghitung login GAGAL.
                Limit::perMinute(120)
                    ->by((string) $request->ip())
                    ->after(fn ($response) => $this->isFailedLoginResponse($response))
                    ->response(fn (Request $request, array $headers = []) => $this->loginThrottleResponse($request, $headers)),
            ];
        });
    }

    /**
     * Determine whether the given response represents a failed login attempt.
     */
    protected function isFailedLoginResponse($response): bool
    {
        if (! $response instanceof RedirectResponse) {
            return false;
        }

        $session = $response->getSession();

        return $session !== null && $session->has('errors');
    }

    /**
     * Build the friendly "too many attempts" response for the login limiter.
     */
    protected function loginThrottleResponse(Request $request, array $headers = []): RedirectResponse
    {
        $seconds = max(1, (int) ($headers['Retry-After'] ?? 60));
        $minutes = max(1, (int) ceil($seconds / 60));

        return redirect()
            ->route('login')
            ->withInput($request->only('email'))
            ->withErrors([
                'email' => __('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => $minutes,
                ]),
            ]);
    }
}
