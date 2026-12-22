<?php

namespace App\Providers;

use App\Contracts\LessonChatbot;
use App\Services\GroqLessonAssistant;
use App\Services\GroqQuota;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The lesson chatbot provider. Set CHATBOT_DRIVER in .env. To add another
        // provider, write a class that implements App\Contracts\LessonChatbot and
        // add one line to this match. See docs/ai-chatbot-contract.md.
        $this->app->bind(LessonChatbot::class, fn ($app) => match (config('services.chatbot.driver')) {
            'groq' => $app->make(GroqLessonAssistant::class),
            default => throw new \InvalidArgumentException(
                'Unknown CHATBOT_DRIVER "'.config('services.chatbot.driver').'".'
            ),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 1. Vite Asset Prefetching (standard for Laravel 11 + Inertia)
        Vite::prefetch(concurrency: 3);

        // 2. Force HTTPS on Render / Production environments
        if (config('app.env') !== 'local' || env('FORCE_HTTPS', false)) {
            URL::forceScheme('https');
        }

        // 3. Rules for every new password (sign-up, reset, change, staff
        // accounts): 8+ characters with upper- and lowercase letters, a number
        // and a symbol. PasswordChecklist.vue shows the same rules.
        Password::defaults(fn () => Password::min(8)->mixedCase()->numbers()->symbols());

        // Lesson assistant: each trainee gets an equal share of the Groq
        // plan's daily requests, asked at any time (routes/web.php).
        RateLimiter::for('lesson-assistant', fn (Request $request) => app(GroqQuota::class)->limits($request));

        // 4. Custom Password Reset Mail Notification
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $url = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            return (new MailMessage)
                ->subject('Reset your SPT Platform password')
                ->greeting("Hello {$notifiable->first_name},")
                ->line('We received a request to reset the password for your PNP SPT Platform account.')
                ->action('Reset Password', $url)
                ->line('This link expires in 60 minutes.')
                ->line('If you did not request a password reset, no action is needed. Your password will not change.')
                ->salutation('PNP SPT Platform');
        });

        // 5. Verification email: says how long the link lasts
        // (config auth.verification.expire).
        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            $minutes = (int) config('auth.verification.expire', 5);

            return (new MailMessage)
                ->subject('Verify your SPT Platform email address')
                ->greeting("Hello {$notifiable->first_name},")
                ->line('Please confirm your email address to finish setting up your PNP SPT Platform account.')
                ->action('Verify Email Address', $url)
                ->line("This link expires in {$minutes} minutes. If it has expired, sign in and choose \"Resend Verification Email\" to get a new one.")
                ->line('If you did not create an account, no action is needed.')
                ->salutation('PNP SPT Platform');
        });
    }
}