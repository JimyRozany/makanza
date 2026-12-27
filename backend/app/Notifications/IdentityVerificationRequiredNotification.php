<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Stage R D106: sent to a new advertiser (registration or "advertise a property") — in-app and by email —
 * explaining that identity verification is required before listings can be submitted or published.
 */
class IdentityVerificationRequiredNotification extends Notification
{
    use Queueable;

    public const TYPE = 'identity.verification_required';

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        [$title, $body] = $this->texts($notifiable);

        return ['type' => self::TYPE, 'title' => $title, 'body' => $body];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$title, $body] = $this->texts($notifiable);
        $arabic = ($notifiable->locale ?? 'en') === 'ar';
        $url = rtrim((string) config('app.frontend_url'), '/').'/'.($arabic ? 'ar' : 'en').'/owner/profile';

        return (new MailMessage)
            ->subject($title)
            ->greeting(($arabic ? 'مرحباً ' : 'Hello ').$notifiable->name)
            ->line($body)
            ->action($arabic ? 'وثّق هويتك' : 'Verify your identity', $url);
    }

    /** @return array{0: string, 1: string} */
    private function texts(object $notifiable): array
    {
        if (($notifiable->locale ?? 'en') === 'ar') {
            return [
                'وثّق هويتك عشان تبدأ تعلن',
                'قبل ما تبعت إعلاناتك للمراجعة أو تنشرها لازم توثّق هويتك برفع صورة البطاقة وش وضهر. لحد ما التوثيق يتم تقدر تتصفح وتجهّز عقاراتك كمسودة.',
            ];
        }

        return [
            'Verify your identity to start advertising',
            'Before you can submit or publish listings, verify your identity by uploading both sides of your national ID. Until then you can browse and prepare your properties as drafts.',
        ];
    }
}
