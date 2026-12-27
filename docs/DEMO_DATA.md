# Demo data for local testing

Loaded by `php artisan migrate:fresh --seed` **only** when `APP_ENV` is `local` or `testing` (`DatabaseSeeder` → `DevDemoDataSeeder`). Never run in production (D: the production admin is created with `app:create-admin`). Re-running `php artisan db:seed --class=DevDemoDataSeeder` is a no-op once `landlord2@makanza.local` exists; use `migrate:fresh --seed` to rebuild.

All accounts use the password `Password123!`.

| Role | Email |
|---|---|
| Platform owner (admin) | admin@makanza.local |
| Landlord (main demo) | landlord@makanza.local |
| Landlord 2 (verified) | landlord2@makanza.local |
| Students | tenant@makanza.local (main demo), tenant2…tenant4@makanza.local |
| Staff | moderator@, finance@, support@, content@ `makanza.local` |

Contents: 3 universities with faculties and student profiles; 5 properties (one pending approval) with units, rooms and beds; 8 listings (published, draft, pending review; whole-unit, room and bed); bookings in every state; one active rental (rent payments paid / overdue / pending confirmation, a due commission, a refund request) and one ended rental; viewing appointments; favorites; 3 conversations with messages (unread counts differ per side); database notifications.

**Stage R demo (2026-12-27):** the six plans (`PlanSeeder`) and two demo payment methods (InstaPay, Vodafone Cash); `landlord@` on **Premium** (identity **not** verified, to show the verification banner and gate), `landlord2@` on **Business** (verified) with a **pending renewal request** and a PDF receipt for the admin queue; listing priority tiers synced; one plan credit spent to feature `landlord@`'s first public listing; 30 days of listing view counts on both advertisers' published listings (statistics screens). No coupons are seeded (create one under Marketing → Subscription coupons).

Suggested checks: student `tenant@` → favorites, bookings, rentals, payments, refunds, viewings, messages, notifications; landlord `landlord@` → booking inbox (accept/reject), payment confirmation, messages, My subscription, Statistics; `landlord2@` → subscription request with a coupon; admin → listing review queue, Finance → Subscriptions/Plans, Marketing → Subscription coupons.
Not seeded: property images (needs real files), contracts (private uploads), nearby places.
