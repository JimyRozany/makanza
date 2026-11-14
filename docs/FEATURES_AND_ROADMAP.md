# Features and Roadmap

Product: a **student housing platform** (Students rent rooms, beds or whole units from Owners; the platform earns a **commission**, Q1 answered). Scope is driven by `ADMIN_REQUIREMENTS.md` (16 admin modules); see `GAP_ANALYSIS.md`.

## Launch scope
| Area | Features | Phase |
|---|---|---|
| Accounts | Register (Student/Owner), login/logout, email verification, password reset, profile, student profile (university, faculty, student id, year), account statuses | done / C / 3e |
| Catalog | Locations, property categories (types), amenities, **universities, faculties, nearby places** (admin managed) | done / 3e |
| Owner | Properties → units → **rooms → beds**, images, rental mode, listings for a unit/room/bed, submit for review, pause/archive, booking inbox, rentals, contracts, rent payment confirmation, maintenance, appointments, dashboard | done (properties, units, images) / C / 3d / 5 / 6 |
| Public | Home, search (location, university distance, category, price, period, rentable type, bedrooms, bathrooms, amenities, availability, featured), sort, pagination, listing details, reviews, city/university/category pages, static pages (CMS), FAQs, banners, contact form, SEO basics | 4 / 8 |
| Student | Favorites, **bookings** (create/track/cancel), rentals, contracts, rent payments (report paid), commissions due, refund requests, maintenance requests, reviews, support tickets/complaints/disputes, appointments, dashboard | 5 / 6 |
| Communication | In-app notifications (database), messaging (polling), notification templates, targeted/bulk sends, notification history, device-token API for the separately built mobile app | 5 / 6 |
| Admin | Dashboard and growth analytics, user management (create/edit/status/verify/delete), property approval/featuring/CRUD, units/rooms/beds/occupancy, bookings and rentals, payments/commissions/refunds, maintenance, reviews moderation, support, notifications, CMS, marketing, reports and CSV/XLSX/PDF export, staff accounts and roles, login history, settings, file management, audit logs | C / 3d / 5 / 6 / 7 / 8 |
| Marketing | Campaigns, discount coupons (commission discount), referral program, featured placement, campaign analytics | 8 |

## Moved out of "Later / Deferred" (now required)
Reviews and ratings · push notification management (contract only) · commissions and platform revenue tracking · payment **records**, overdue detection and refunds (record-keeping, no gateway) · lease/contract documents (private disk) · user and property verification · advanced admin roles (staff accounts, `support_agent`/`moderator`/`finance`) · featured/promoted placement · reports and data export · bilingual Arabic/English (default: at launch, Q4).

## Still later (no dependency from launch scope)
Payment gateway and online collection (Q19) · e-signature · real-time messaging · saved searches and alerts · map-based search (Q9) · similar listings · image thumbnails/optimization · landlord subscriptions/plans (revenue model is commission) · agencies/co-owners (`property_memberships`) · co-occupant accounts (Q22) · campaign impressions/click tracking (Q32) · staff 2FA (Q27) · admin inspection of private messages (Q35) · dashboard snapshot tables (only if profiling needs them).

## Dependencies and priorities
```
P1 Foundation → P2 Auth/Roles → P3a Reference data → P3b Properties/Units → P3c Images        (done)
   → C Compatibility batch (rooms/beds, rental_mode, approval, user statuses, admin property perms)
   → P3d Listings (+ settings, audit_logs, status_histories) → P3e Universities/Faculties/Nearby/Categories
   → P4 Public site → P5 Bookings → Rentals → Payments/Commissions
   → P6 Notifications/Messaging/Reviews/Support/Maintenance → P7 Admin dashboard, Reports/Export, Staff
   → P8 CMS + Marketing → P9 Hardening/Launch
Dependencies: rentals ← bookings ← listings ← rentables ← approved properties; payments/commissions ← rentals + settings;
reviews/maintenance/disputes ← rentals; coupons ← commissions; exports ← analytics queries + private disk + queue.
```
Priority order: security & authorization → listing workflow → search → bookings/rentals → money records → communication/support → admin tooling → CMS/marketing.
