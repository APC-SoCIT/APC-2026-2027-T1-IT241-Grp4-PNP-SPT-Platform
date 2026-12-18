<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminder to finish one or more courses (bell and email). Sent weekly by the
 * platform, or by a supervisor from the Reminders page.
 *
 * @param  array<int, array{course_title: string, status: string, modules_done: int, modules_total: int}>  $courses
 */
class TrainingReminder extends Notification
{
    public function __construct(private array $courses) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function titles(): string
    {
        return collect($this->courses)->pluck('course_title')->map(fn ($t) => "\"{$t}\"")->join(', ', ' and ');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Reminder: finish your SPT training')
            ->greeting("Hello {$notifiable->first_name},")
            ->line(count($this->courses) === 1
                ? 'You still have a course to finish on the SPT Platform:'
                : 'You still have courses to finish on the SPT Platform:');

        foreach ($this->courses as $c) {
            $progress = $c['modules_total'] > 0 ? " ({$c['modules_done']} of {$c['modules_total']} modules done)" : '';
            $reset = $c['status'] === 'Course reset' ? ' - redo the course to get 3 new final exam attempts' : '';
            $mail->line("- {$c['course_title']}{$progress}{$reset}");
        }

        return $mail
            ->action('Continue training', route('courses.index', ['tab' => 'mine']))
            ->line('Complete every lesson and quiz, then pass the final exam to earn your certificate.')
            ->salutation('PNP SPT Platform');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'url' => route('courses.index', ['tab' => 'mine'], false),
            'message' => "Reminder: you still need to finish {$this->titles()}.",
        ];
    }
}
