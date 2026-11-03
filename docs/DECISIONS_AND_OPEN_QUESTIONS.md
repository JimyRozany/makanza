# Decisions and Open Questions

## A. Decisions made (confirmed or reversible defaults)
| # | Decision | Type |
|---|---|---|
| D1 | Laravel + MySQL + Next.js; modular monolith; no Repository pattern | Confirmed |
| D2 | Mobile app out of scope; API is client-agnostic | Confirmed |
| D3 | Sanctum SPA cookies for the website, bearer tokens for other clients | Default (depends on Q10) |
| D4 | Spatie Laravel Permission for roles/permissions | Default |
| D5 | One primary landlord per property in MVP (`properties.landlord_id`) | Default (see Q12) |
| D6 | One active listing per unit (DB-enforced) | Default |
| D7 | Money = DECIMAL(14,3) + currency code | Default |
| D8 | Accepted request = intent only; no auto-reject/unpublish | Default, reversible |
| D9 | Request expiry 14 days (setting) | Default |
| D10 | Messaging in Phase 6 (after core request flow) because it depends on listings/requests and polling is enough initially | Default |
| D11 | Editing a published listing does not require re-review (`listing.reedit_requires_review=off`) | Default, reversible |
| D12 | Admins cannot read private messages in MVP | Default |
| D13 | OpenAPI 3.0 specification & interactive docs generated with Knuckles Scribe (`knuckleswtf/scribe`), served at `/docs` | Confirmed |

## B. Open questions
| # | Question | Why it matters | Options | Blocks start? |
|---|---|---|---|---|
| Q1 | Revenue model | affects future tables/permissions | subscriptions, commission, promotion, ads, agency plans, none | No (kept out of core) |
| Q2 | Supported currencies | seed data, display rounding | single (e.g. EGP) vs multiple | No (seed list editable) |
| Q3 | Launch locations | seed `locations` | country/cities list | No for P1–2; needed by P3 seed |
| Q4 | Arabic + English at launch? | RTL, translatable content columns, SEO routes (`/ar`) | EN only; AR+EN | No, but decide before P4 |
| Q5 | Initial property categories | `property_types` seed | apartment, villa, studio, room, … | No |
| Q6 | Rental periods | enum values | daily/weekly/monthly/yearly (current) | No |
| Q7 | Verification requirements at launch | private storage, admin queue | none; landlord ID check; ownership docs | No (post-MVP default) |
| Q8 | File storage provider | media disk config | local disk; S3-compatible | No (local first) |
| Q9 | Map provider | frontend component, API keys, ToS | none at launch; Google/Mapbox/OSM-based | No |
| Q10 | Deployment topology (same registrable domain?) | decides cookie auth vs BFF | same parent domain (recommended); different domains → BFF proxy | **Yes before P2** |
| Q11 | Email/notification providers | verification/reset emails | SMTP, transactional provider, SMS later | Before P2 email flows (log driver locally) |
| Q12 | Can landlords manage properties for other owners in MVP? | ownership schema | no (current); co-owner/agency later | No |
| Q13 | Can one account be both landlord and tenant? | role model, UX | single role; multi-role | No |
| Q14 | Does editing a live listing need re-review? | moderation load vs abuse | default no | No |
| Q15 | Should accepting a request auto-pause the listing? | double-booking expectations | no (current); optional per-listing flag | No |
| Q16 | Time-zone handling per country | appointment display | single zone vs per-location zone | No |

Until answered, build with the defaults in section A and keep the affected areas isolated (settings, seed data, one policy helper).
