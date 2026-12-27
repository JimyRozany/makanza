<?php

namespace Database\Seeders;

use App\Models\CmsPage;
use App\Models\Faq;
use Illuminate\Database\Seeder;

/**
 * Phase 8.1 CMS starting content (idempotent): the four system pages as empty drafts (the website keeps its
 * placeholders until a page is published) and the FAQs from the website design, so staff can edit them.
 */
class CmsSeeder extends Seeder
{
    public function run(): void
    {
        $titles = [
            'about' => ['About MAKANZA', 'عن مكانزا'],
            'contact' => ['Contact us', 'تواصل معانا'],
            'privacy' => ['Privacy Policy', 'سياسة الخصوصية'],
            'terms' => ['Terms & Conditions', 'الشروط والأحكام'],
        ];
        foreach ($titles as $key => [$en, $ar]) {
            CmsPage::query()->firstOrCreate(['key' => $key], [
                'slug' => $key, 'type' => 'system', 'title' => $en, 'body' => null,
                'translations' => ['ar' => ['title' => $ar, 'body' => null]], 'status' => 'draft',
            ]);
        }

        if (Faq::query()->exists()) {
            return;
        }
        $faqs = [
            ['How do I find a place on MAKANZA?', 'Use the search at the top: choose to buy or rent, the area or a university, the property type and your budget. Then filter, compare and save the places you like.', 'إزاي ألاقي مكان على مكانزا؟', 'استخدم البحث اللي فوق: اختار شراء ولا إيجار، والمنطقة أو الجامعة، ونوع العقار، وميزانيتك. وبعدين فلتر وقارن واحفظ اللي عجبك.'],
            ['Are listings verified?', 'Listings with the Verified badge were reviewed by our team — owner identity and that the place matches its photos. Listings without it haven’t been reviewed yet.', 'الإعلانات متوثقة؟', 'الإعلانات اللي عليها «متوثق» فريقنا راجعها — هوية المالك وإن المكان زي الصور. اللي من غيرها لسه ما اتراجعتش.'],
            ['Can I contact the property owner directly?', 'Yes — message owners through MAKANZA. Phone numbers are shared once the owner accepts your request.', 'أقدر أكلم صاحب العقار على طول؟', 'أيوه — ابعت للمالك من خلال مكانزا. رقم التليفون بيظهر لما المالك يقبل طلبك.'],
            ['Can I rent a single room or bed?', 'Yes, in student housing. Choose Student housing, then Per room or Per bed — each listing shows which rooms or beds are free and their price.', 'أقدر أأجر أوضة أو سرير بس؟', 'أيوه، في سكن الطلبة. اختار سكن طلبة وبعدين بالأوضة أو بالسرير — كل إعلان بيوضح الأوض أو السراير الفاضية وسعرها.'],
            ['How do I arrange a property viewing?', 'Open a listing, choose a room or bed, and tap Request a viewing. The owner confirms a time with you.', 'إزاي أحجز معاينة؟', 'افتح الإعلان، اختار أوضة أو سرير، ودوس اطلب معاينة. المالك هيأكد المعاد معاك.'],
            ['What happens after I submit a booking request?', 'A booking request is not a confirmed rental. The owner reviews and replies; the rental is confirmed only once you both sign the agreement. Track every step in your dashboard.', 'إيه اللي بيحصل بعد طلب الحجز؟', 'طلب الحجز مش إيجار مؤكد. المالك بيراجع ويرد؛ والإيجار بيتأكد بس لما تمضوا العقد. تابع كل خطوة من لوحتك.'],
        ];
        foreach ($faqs as $i => [$question, $answer, $questionAr, $answerAr]) {
            Faq::query()->create([
                'question' => $question, 'answer' => $answer, 'category' => 'general', 'sort_order' => $i + 1, 'is_active' => true,
                'translations' => ['ar' => ['question' => $questionAr, 'answer' => $answerAr]],
            ]);
        }
    }
}
