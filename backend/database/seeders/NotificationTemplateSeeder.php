<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

/** System notification templates (editable, never deletable). Safe to run in every environment. */
class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['broadcast.announcement', 'database', 'en', 'Message from {{platform_name}}', 'Hello {{name}}, we have an update for you on {{platform_name}}.'],
            ['broadcast.announcement', 'database', 'ar', 'رسالة من {{platform_name}}', 'مرحباً {{name}}، لدينا تحديث لك على {{platform_name}}.'],
            ['booking.requested', 'database', 'en', 'New booking request', 'Hello {{name}}, you have a new booking request for {{listing_title}}.'],
            ['booking.requested', 'database', 'ar', 'طلب حجز جديد', 'مرحباً {{name}}، لديك طلب حجز جديد على {{listing_title}}.'],
            ['payment.overdue', 'database', 'en', 'Rent overdue', 'Hello {{name}}, your payment of {{amount}} due on {{due_date}} is overdue.'],
            ['payment.overdue', 'database', 'ar', 'إيجار متأخر', 'مرحباً {{name}}، دفعتك بقيمة {{amount}} المستحقة في {{due_date}} متأخرة.'],
        ];
        foreach ($rows as [$key, $channel, $locale, $subject, $body]) {
            $template = NotificationTemplate::query()->firstOrNew(['key' => $key, 'channel' => $channel, 'locale' => $locale]);
            if (! $template->exists) {
                $template->forceFill(['subject' => $subject, 'body' => $body, 'is_system' => true, 'is_active' => true])->save();
            }
        }
    }
}
