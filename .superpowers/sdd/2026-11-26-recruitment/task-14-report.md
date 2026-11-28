# Task 14: the candidate's personal link (report)

Commit: `7c3081c92 Reclutamiento: enlace personal del candidato para seguir, retirarse y pedir sus datos`

## What was built

### Routes

All routes are in `routes/recruitment-public.php`, inside the existing sessionless group, so they inherit `careers-view`, `ResolveCareersTenant` (404 when the module is off or stopped) and `HandleCareersRequests`. They are registered before `careers.show`.

| Name | Method and path | Middleware |
|---|---|---|
| `careers.status.show` | `GET empleos/{company}/seguimiento` | — |
| `careers.status.enter` | `GET …/seguimiento/{token}` | `throttle:careers-link` |
| `careers.status.open` | `POST …/seguimiento/{token}` | `throttle:careers-link`, `RejectCrossSiteRequests` |
| `careers.status.withdraw` | `POST …/seguimiento/{application}/retirar` | `RejectCrossSiteRequests` |
| `careers.status.data` | `POST …/seguimiento/datos` | `RejectCrossSiteRequests` |
| `careers.status.ai` | `POST …/seguimiento/ia` | `RejectCrossSiteRequests` |
| `careers.status.link` | `POST …/seguimiento/nuevo-enlace` | `RejectCrossSiteRequests`, `throttle:careers-link-request` |

- `{token}` is constrained to `[0-9a-f]{64}`, so `datos`, `ia`, `nuevo-enlace` and `retirar` can never match the token route, whatever the order.
- `{application}` is constrained to a UUID.
- Limiters:
  - `careers-link`: 30 per minute per `AddressKey` and 10 per minute per token hash (copied from `worker-link`).
  - `careers-link-request`: 10 per hour per address and 5 per hour per email hash. The numbers are in `config/recruitment.php` → `rate_limits`.

### `Support/CandidateLinks`

- **`issue(Candidate): string`**
  - Generates `bin2hex(random_bytes(32))` and stores only its sha256, with `expires_at` 7 days out.
  - In one transaction it first deletes the candidate's earlier tokens: a new link voids the old ones.
  - Returns the `careers.status.enter` URL.
- **`opens(token)`** checks the token without spending it.
- **`spend(token)`** spends it with one conditional UPDATE, so of two concurrent POSTs only one wins.
- **`cookie(candidateId)`** builds `candidate_access`:
  - the value is `{id}.{exp}.{hmac}`, where the HMAC is computed with `app.key` over the tenant, the candidate and the expiry;
  - it lasts 60 minutes and is `HttpOnly`, `Secure` and `SameSite=Lax`;
  - its path is `/empleos/{company}/seguimiento`.
  - The cookie is attached to the redirect with `withCookie`, because this group has no `EncryptCookies` or queued-cookie middleware.
- **`candidate(Request)`** checks the cookie's shape, UUID, expiry and HMAC with `hash_equals`, then reads the candidate in the current company, excluding blocked candidates.
- Config: `recruitment.candidate_link` = `{days: 7, cookie_minutes: 60}`.

### `CandidateStatusController`

It follows the WorkerAccess pattern.

- **GET with a token:**
  - if the link is valid, it renders `recruitment/public/link` with the «Ver mi postulación» button and spends nothing;
  - otherwise it renders `recruitment/public/link-expired` with status 410.
- **POST with a token:**
  - if the link works, it spends it and redirects to the status page with the cookie;
  - if not, it redirects back to the GET, which shows link-expired.
- **Status page:**
  - with no valid cookie, it renders the same link-expired screen with 410;
  - every status response sends `Cache-Control: no-store, private`.
- **The three actions** redirect to the status page. Because there is no session, the page shows the result from the database: withdrawn, ARCO filed, AI opposed.
- **Withdraw** finds only an active application of the cookie's candidate. Anything else gives 404, and so does a repeat.
- **`nuevo-enlace`** (`CandidateLinkRequest`):
  - It always answers JSON 202 `{"requested":true}` with `no-store`.
  - It dispatches `Jobs/SendCandidateLink` only when an unblocked candidate has that email.
  - It logs `recruitment.candidate_link_requested` with `matched`, never the email.

### Actions

- **`WithdrawApplication`**
  - One conditional UPDATE: active → `withdrawn`, with `disposed_at = now` and `disposed_by_user_id = null`.
  - Then a `stage_transitions` row in which `from_type` and `to_type` are both the current stage type, with `actor_key = 'candidate'` and the application's `source_id`.
  - Logs `recruitment.application_withdrawn`.
- **`FileDataRequest`**
  - Creates `data_requests` with type `access`, `received_at = now` and `due_on` = the day in `app.display_timezone` + `config('recruitment.data_request_days')` (20, a new config key).
  - If an `access` request is already open, it returns that one: no duplicate and no second email.
  - Dispatches `Jobs/DataRequestReceived` (`tries` 3, `backoff` [60, 300]), which emails every member returned by `Members::holding('manage-candidate-privacy')`. The email is `Notifications/DataRequestReceived`, in «tú», and names nobody.
  - Logs `recruitment.data_request_filed`.
- **`OpposeAi`** follows the Task 13 model.
  - If the candidate already opposes, it does nothing.
  - Otherwise it revokes every open `ai_assessment_notice` row. If there was none, it creates one at the current `privacy_notice_version`, revoked at once.
  - Logs `recruitment.ai_opposed`.
- **Helper for Task 22:** `Candidate::opposesAi(): bool`.
  - It reads the latest `ai_assessment_notice` row, ordered by `given_at desc, created_at desc`, and returns true when that row has `revoked_at` set.

### The link in the application email (the Task 13 seam)

- The link is issued in `Jobs/ApplicationReceived::handle` (via `CandidateLinks::issue`), not in `Apply`. This keeps the plaintext token out of the queue payload.
- `Notifications/ApplicationReceived` takes the URL and adds it as the action «Ver mi postulación» after the template's lines, so the template paragraphs stay `introLines`.
- The seam comment in `Apply` is removed.

### `Support/CandidateStatusPage` (props)

- **Per application:**
  - `vacancy` (its title);
  - `state` (`active`, `withdrawn`, `ended`, `hired`);
  - `stage`, the candidate's wording per `StageType`: Recibida, En revisión, Entrevista, Evaluación, Oferta, Contratación;
  - `step` (1–6), with `stages` as the six `StageType`s (`done`/`current`/`pending`) for `StageBar`;
  - `message`; a rejected application shows only «El proceso terminó. Gracias por su interés.»;
  - `withdrawUrl`, present only when active;
  - `offer`, present only when a `Sent` offer exists: version, expiry, salary and start date.
- **Candidate level:** `dataRequest` (`receivedOn` and `dueOn` of the open request), `opposesAi`, `dataRequestDays` and `urls`.
- **Never in the props:** internal stage names, the rejection reason, the email or the candidate's name. Tests assert this.
- Date columns are formatted without shifting the time zone; moments are shown in Mexico City time.

### Frontend

- **Pages:**
  - `pages/recruitment/public/status.tsx`
  - `pages/recruitment/public/link-expired.tsx`
  - `pages/recruitment/public/link.tsx`
- **Components:**
  - `components/recruitment/candidate-application-card.tsx` (Badge, «Etapa N de 6», StageBar, message, ConfirmDialog to withdraw);
  - `candidate-offer-card.tsx`;
  - `candidate-privacy-actions.tsx`;
  - `candidate-link-request.tsx`.
- **Hook** `hooks/use-candidate-link-request.ts` (`useHttp`, JSON).
- **Types** in `types/careers.ts`.
- **Frame:** `CareersShell`, with `StatusMessage` for the link and expired screens.

## Deviations from the artboards (to note in the PR)

- **Several applications.** The artboard shows one application and puts «Retirar mi postulación» in «Sus datos y su decisión». Withdrawing is per application, so the button moved into each application's card.
  - The data section keeps «Pedir mis datos» and «Me opongo a la revisión con IA».
  - Its sentence leaves out the correction and withdrawal parts, because those actions are not there.
- **The link-expired page asks for the email.** The brief requires the request to be throttled per email, and the artboard has only a button. Its text now says «Escriba el correo con el que se postuló y le mandamos uno nuevo».
- **`recruitment/public/link` has no artboard.** It is the screen with the «Ver mi postulación» button that the WorkerAccess pattern requires. It reuses `StatusMessage` like link-expired, with the `MailCheck` icon and the title «Su enlace está listo».
- **The offer block.** It shows only salary and start date, plus version and expiry. Acepto/Declino and the evidence note are a marked seam for Task 20 in `candidate-offer-card.tsx` and `CandidateStatusPage::offer()`.
- **`UNRECORDED` is unchanged.** `recordable()` records only pages whose props carry `tenant` and `auth.user`. The public careers pages carry neither, so they are never recorded. Adding them would be dead config.

## Tests

### `tests/Feature/Recruitment/CandidateStatusTest.php`: 39 tests, 337 assertions

It declares `mutates(...)` for `CandidateLinks`, `CandidateStatusPage`, `CandidateStatusController`, `WithdrawApplication`, `FileDataRequest` and `OpposeAi`.

**Routes and the link**
- The status routes resolve to `careers.status.*`, not `careers.show`. This covers each path, including `retirar`, `datos`, `ia` and `nuevo-enlace`.
- Without the module, every status address gives 404.
- The token is 32 random bytes, stored only as its sha256, and lasts 7 days.
- GET does not consume the token.
- POST consumes it once; a second POST shows link-expired (410).
- A link that is unknown, expired or of another company opens nothing.
- A new link invalidates the old one.

**The cookie**
- The cookie only works under its path and for 60 minutes. The test checks:
  - the cookie's attributes;
  - another company, a tampered value and no cookie;
  - 59 minutes is still valid and 60:01 is not.
- The board and the vacancy page still set no cookie.

**The status page**
- Each application uses the candidate's wording; internal stage names, rejection details and other candidates' applications never appear.
- A wording for each of the six stage types.
- No email and no candidate object in the props.

**Actions**
- Withdraw:
  - sets disposition withdrawn and writes a stage transition;
  - a repeat gives 404;
  - only the cookie's candidate can withdraw (another candidate gives 404), only with the cookie, and only from this site (cross-site gives 403).
- Data request:
  - starts the legal clock, due 2026-12-17 from the 27th;
  - only the owner is emailed, not the viewer, and the email names nobody;
  - an open request is not filed twice;
  - the clock counts from the day in Mexico, not in UTC.
- Opposing the AI:
  - with an existing notice row it blocks assessments, and opposing again adds nothing;
  - a candidate with no notice row gets a revoked notice of the current version;
  - `opposesAi` follows only the latest notice row, and ignores other purposes and other candidates.

**Emails**
- The application email carries a working personal link: the end-to-end test POSTs the email's `actionUrl` and opens the status page.
- Requesting a new link:
  - gives the same response whether the email exists or not;
  - the email's link works;
  - it is throttled per email at 5 per hour across addresses and per address at 10 per hour;
  - an invalid email gives 422 with «Escriba un correo válido.»;
  - cross-site gives 403.
- A blocked candidate gets no link.

### `tests/Browser/RecruitmentCandidateStatusTest.php`: 7 tests, all through `visitPage` (axe, CSP and English checks)

- A phone in light and dark: link → «Ver mi postulación» → status → Pedir mis datos → oponerse → retirar, with the confirmation dialog.
- link-expired, light on a phone and dark on desktop, with a request for a new link.
- The status page with no cookie shows the expired screen.
- The status page on desktop in light and dark.
- The `Secure` cookie works over the test's http on localhost.

### TDD evidence

- **RED:** `php artisan test --compact tests/Feature/Recruitment/CandidateStatusTest.php` gave 39 tests, 0 passed. The failures were the expected ones: «Expected 'careers.status.show' but got 'careers.show'», «The route empleos/acme/seguimiento/a1a1… could not be found», and missing classes (`CandidateLinks` and the others). No route or code existed yet.
- **GREEN fixes along the way:**
  - A test-helper bug: `withUnencryptedCookie` persists across requests, so a «no cookie» request now sends an empty value. This changed setup only, not any assertion.
  - Dropped an `assertNotSentTo(AnonymousNotifiable)` that cannot tell routes apart. `assertSentOnDemandTimes(1)` with the owner's address covers it.
  - A real bug: a `date` column (`due_on`) was shifted by the time zone and showed the 16th instead of the 17th. Fixed in `CandidateStatusPage::date()`.
- **GREEN:**
  - Feature: `{"result":"passed","tests":39,"passed":39,"assertions":337}`.
  - Browser (after `npm run build`): `{"result":"passed","tests":7,"passed":7}`.
- **Task and registry tests:** CandidateStatusTest, ApplyTest, CareersPageTest, CareersPageContentTest, RouteSecurityTest, FormRequestAuthorizationTest, RecruitmentPermissionsTest, Unit and Feature PaginatedListsTest, ArchitectureTest, FrontendArchitectureTest, BrowserCoverageTest, Unit and Feature DesignSystemTest, DesignTokensOnlyTest, DesignSystemReuseTest and IndexablePagesTest gave `{"result":"passed","tests":891,"passed":891}`.
- **Static checks:**
  - `vendor/bin/pint --dirty --test` passed;
  - `vendor/bin/phpstan analyse app/Modules/Recruitment config/recruitment.php routes/recruitment-public.php` found 0 errors;
  - `npx tsc --noEmit` is clean;
  - `npx vp lint resources/js` is clean.
- **Manual check:** screenshots of link-expired (phone), status (phone, light) and status (desktop, dark) were reviewed, then deleted. The full 375/768/1024/1350/2000 pass and `/impeccable critique`/`polish` were not run.

## Registries

`RouteSecurityTest` has the 7 names in `publicRouteNames()` with their reasons, in `credentialAddresses()` and in the sessionless dataset. `TemplateAccessUnchangedTest` does not exist (grep).

## Concerns

- **The cookie is `Secure` unconditionally.** On a plain-http host other than localhost, such as a LAN IP in development, the browser drops it. Production is https, and the browser tests pass on localhost.
- **A retry of `ApplicationReceived` or `SendCandidateLink`** issues a new token and voids the previous one, so an email sent on an earlier attempt that did go out would hold a dead link. This is rare, and it is the price of keeping tokens out of the queue.
- **No `RecordAudit` for the candidate's actions.** Withdraw, ARCO and AI opposition are logged only: they have no panel user, and the audit trail is for actions inside the panel.
- **The HR email has no action link**, because `tenant.recruitment.privacy.*` does not exist yet. The seam comment is in `Jobs/DataRequestReceived` for Task 25.
- **`DemoStoriesTest`** was not run; it is known red until Task 30.

## Files

New:
- `app/Modules/Recruitment/Actions/{WithdrawApplication,FileDataRequest,OpposeAi}.php`
- `Http/Controllers/Public/CandidateStatusController.php`, `Http/Requests/CandidateLinkRequest.php`
- `Jobs/{DataRequestReceived,SendCandidateLink}.php`, `Notifications/{DataRequestReceived,CandidateLink}.php`
- `Support/{CandidateLinks,CandidateStatusPage}.php`
- `resources/js/pages/recruitment/public/{status,link,link-expired}.tsx`
- `resources/js/components/recruitment/candidate-{application-card,offer-card,privacy-actions,link-request}.tsx`
- `resources/js/hooks/use-candidate-link-request.ts`
- `tests/Feature/Recruitment/CandidateStatusTest.php`, `tests/Browser/RecruitmentCandidateStatusTest.php`

Modified:
- `Actions/Apply.php` (seam comment removed)
- `Jobs/ApplicationReceived.php`, `Notifications/ApplicationReceived.php`
- `Models/Candidate.php` (`opposesAi`)
- `Providers/RecruitmentServiceProvider.php` (limiters)
- `config/recruitment.php`, `routes/recruitment-public.php`, `resources/js/types/careers.ts`, `tests/Feature/RouteSecurityTest.php`

## Fixes after self-review (commit 2)

- **Flaky ordering.** In «shows each application…», two applications had the same `applied_at` under frozen time, and the tie fell to UUID order. The `$ended` application is now created one minute later. `php artisan test --compact --filter="candidate.s words"` ran 10 times: 10/10 passed.
- **Log coverage for mutation.** New test: «logs every step by ids, never the email nor the link».
  - It asserts the exact sequence of `recruitment.*` events and their context, including `matched` true and false.
  - It asserts that neither the email, nor the token, nor its sha256, nor the cookie is logged.
  - It was written after the code, so for RED I commented out `Log::info('recruitment.ai_opposed')` in `OpposeAi`: the test failed. With the line restored, it passes.
- **Cross-tenant check by URL.** Another company's application id, posted with acme's cookie, gives 404. The module-off dataset now also covers `ia` and `retirar`.
- **Unique ids.** `CandidateOfferCard` takes the application id, so `id` and `aria-labelledby` stay unique when several offers are on the page.
- **Copy.** The badge for an ended process now reads «Terminada», to agree with «postulación».
- **GREEN:**
  - CandidateStatusTest: 42/42, 346 assertions.
  - CandidateStatusTest + ApplyTest + RouteSecurityTest + Architecture + FrontendArchitecture + BrowserCoverage: 510/510.
  - Browser, after `npm run build`: 7/7.
  - Pint, tsc and `vp lint` are clean.

## Fix round 1 (Important #1: a double tap filed ARCO twice)

- **Migration** `2027_02_05_100900_keep_one_open_data_request.php` adds a partial unique index: `data_requests_one_open_per_kind ON data_requests (tenant_id, candidate_id, type) WHERE status = 'open'`.
- **`FileDataRequest`** uses `createOrFirst` on `(candidate_id, type access, status open)`. Laravel runs it in a savepoint and falls back to `first()` on a unique violation. The HR email and the log go out only when this call created the row (`wasRecentlyCreated`).
- **`OpposeAi`** runs under `lockForUpdate` on the candidate row, in a transaction. Of two concurrent calls, the second sees the first's revocation.
- **UI.** `candidate-privacy-actions.tsx` disables both buttons («Pedir mis datos» and «Me opongo…») while a send is in flight (`router.post` `onStart`/`onFinish`). There is no automated test of the disabled state, because a timing-based browser check would be flaky. Commit 1's browser flow still presses both buttons.
- **Tests:**
  - «the database keeps one open request of a kind per candidate»: a second open `access` row throws `UniqueConstraintViolationException`. An answered request and an open one of another type are allowed.
  - «a request filed while another is open is that request, told once»: the call returns the existing row, the table still holds one row, and nothing is sent.
  - I could not reproduce a true concurrent race inside the test transaction. A competing insert made from a model event lives inside `createOrFirst`'s savepoint and is rolled back with it. The index test is what proves the database enforcement.
  - The existing sequential test still covers one row and one email.
- **RED:** `php artisan test --compact --filter="one open request|being filed"` gave 2 failures:
  - «Exception [UniqueConstraintViolationException] not thrown» (there was no index);
  - the race-shaped first version returned a second, new row instead of the competing one.
- **GREEN:**
  - CandidateStatusTest: 44/44, 350 assertions.
  - With Unit/ArchitectureTest and FrontendArchitectureTest: 450/450.
  - Browser RecruitmentCandidateStatusTest (after `npm run build`): 7/7.
  - Pint passed; PHPStan on `app/Modules/Recruitment` and the migration found 0 errors; `npm run check` and `npm run types:check` are clean.
- **Not done here:** the UI close-out (`/impeccable` and the five widths), which the controller deferred to the branch close-out. The review's minor items are left as they are.
