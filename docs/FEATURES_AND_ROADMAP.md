# Features and Roadmap

## MVP (launch scope)
| Area | Features |
|---|---|
| Accounts | Register (tenant/landlord), login/logout, email verification, password reset, profile |
| Catalog | Locations, property types, amenities (admin managed) |
| Landlord | Properties, units, images, listings, submit for review, pause/archive, request inbox, appointments, dashboard overview |
| Public | Home, search (location, type, price, period, bedrooms, bathrooms, amenities, availability), sort, pagination, listing details, city/category pages, static pages, SEO basics |
| Tenant | Favorites, rental requests (create/track/cancel), appointments, dashboard |
| Communication | In-app notifications (database), messaging (polling) |
| Admin | Dashboard metrics, user management, listing moderation, reports, audit logs, settings, locations/types/amenities |

## Later (post-MVP, no dependency from MVP)
Email/push notification providers · real-time messaging · saved searches & alerts · reviews/ratings · map-based search · similar listings · image thumbnails/optimization · bilingual Arabic/English if not in MVP · analytics for landlords · advanced admin roles.

## Deferred commercial features (revenue model **undecided**)
Landlord subscriptions · commissions · paid/featured promotion · agency plans · advertising · premium services. Technical implications are in `DATABASE.md §8` and `DECISIONS_AND_OPEN_QUESTIONS.md`. No payment code in the MVP.

## Future lease management
Leases created from an accepted request; parties, term, renewal, documents (private storage), status history. Needs: `leases`, `lease_parties`, private-disk document access, new policies, e-signature decision.

## Future verification
Landlord/identity/ownership verification with private document upload, admin review queue, `verification_status` surfaced as a trust badge. Needs: private storage, `property_verifications`, new admin permission `verifications.review`, retention/privacy policy.

## Future organizational accounts
Agencies, staff roles, co-owners, agency reporting. Needs `agency_*` tables + `property_memberships`; ownership logic stays in one policy helper.

## Dependencies and priorities
```
P1 Foundation → P2 Auth/Roles → P3 Catalog/Properties/Listings → P4 Public site/Search
                                              └──────────────→ P5 Tenant/Landlord workflows → P6 Messaging/Admin → P7 Launch
Later modules depend on: leases ← requests; payments ← leases; verification ← landlord profiles; agencies ← ownership policy.
```
Priority order: security & authorization → listing workflow → search → requests → messaging → admin tooling → commercial.
