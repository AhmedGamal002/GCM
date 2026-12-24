# User Guide — Data Entry

> Arabic version: [`data-entry.ar.md`](data-entry.ar.md) · Last updated: FRD V01.14 review

Data Entry is responsible for **creating, editing, and deactivating users, drivers, vehicles, and asset data** — near admin-parity across all of it (see the one exception in section 6).

---

## What you see in the sidebar

Dashboard, then an **Accounts** section (Users · Drivers), a **Fleet & Assets** section (Vehicles · Assets — with a Capacities sub-item under Assets), an **Operations** section (Facilities · Services · Contractors) and a **Clients & Projects** section (Client Companies). Any other link (Roles & Permissions, and the demo template scaffold) is **hidden** — and if you open it manually it returns "You don't have permission to view this data."

## 1. Sign in and profile

- `/login` with email + password.
- **How long a sign-in lasts:** counted from the moment you sign in, even while you are working. Normally one full day; the System Admin sets it. Ten minutes before the end a notice shows at the bottom of every page. If the time runs out while you are filling in a form, sign in from the new tab the notice opens and come back: what you typed is still there. The verification code stays accepted for the same time.
- **My Profile** from the top bar: change your profile photo **and your password** (the "Security" tab — you enter your current password first). You can also upload your own **signature image and operational stamp image** (both optional, PNG/JPG, max 2 MB — private files). Name and email are read-only. If you forget your password use "Forgot Password" on the login page.

## 2. Users — `/app/user/list`

- **You do not see the System Admin account** — not in the list, search, export, or by direct link (403).
- **View** the list of GCM staff accounts (not drivers — they have their own page) + **export** (Excel / PDF).
- **Create** a new account (data_entry or auditor — there is no "system_admin" option here at all; optional signature + stamp images like the other accounts), or a **client account** (Project Manager / Auditor of a client company, with all or specific projects + signature/stamp images), or a **contractor user** (of an active contractor) from the "Add User" menu.
- **Edit** any account (except drivers; client accounts are edited on their own client-account form, which the Edit button opens) — and set a **new password** (optional) from the edit page. **You cannot edit the System Admin's account** or change its status (returns 403).
- **Status:** you can move an account to **"on vacation"**, or **deactivate / reactivate it**.
  - **The one exception:** the **System Admin's own account** — nobody can touch it, System Admin included.

## 3. Drivers — `/app/driver/list`

- **View** the full list + stat cards + filters (including GCM/contractor affiliation) + **export**.
- **Create** a new driver (the full form: account basics + default vehicle + residence/license/operational license/insurance + optional entry permits).
- **Edit** any driver's data — including a **new password** (optional) from the edit page.
- **Status:** same as Users — "on vacation", or deactivate/reactivate.

## 4. Vehicles — `/app/vehicle/list`

> Vehicle categories are managed by the **System Admin only** (Vehicles ← Categories is not shown to you), but categories appear normally in the filter and the vehicle form.

- **View** the full list + stat cards + filters + **export** (Excel / PDF).
- **Create** a new vehicle (the full form: basics + photos + documents + entry permits) — including directly in "deactivated" status if needed.
- **Edit** any existing vehicle.
- **Status:** you can move a vehicle to **"on maintenance"**, or **deactivate / reactivate it**.

## 5. Assets — `/app/asset/list`

- **View** + stat cards (containers and tanks separately) + filters + **export**.
- **Create** a new asset (name, type, capacity category, compatible vehicle categories, purchase date, ...) — including directly in "deactivated" status if needed.
- **Edit** an asset: **name and additional data** — everything else is locked after creation.
- **Status:** "on maintenance", or **deactivate / reactivate**.
- **Insert an asset into a project** (`/app/asset/insert-into-project`): company → active project → type → available asset. The asset then shows as "In a project" + the project name.

### Assets capacities — `/app/asset-category/list`
- **Create** a new capacity.
- **Edit:** everything until the capacity is used in a trip, then the name and the additional data only.
- No delete, no deactivate.
- The list's eye icon opens a **details page** (client add-on): the capacity's data plus a table of the assets carrying it.

## 6. Intermediate facilities — `/app/facility/list`

- **View** + stat cards (one per environmental service) + search (name / prefix) + filters + **export**.
- **Create** a facility: name, prefix (3 English letters, unique, locked after creation), logo, environmental service (recycling also needs the recycling efficiency %), status, address, map link, contract (number, dates, attachment), additional data.
- Saving generates the facility's **ID** (prefix + running number, `ALF-0001`...) — same as Client Companies.
- **Edit:** the name and the optional data only (logo, address, contract number — **digits only** — dates, attachment, additional data). The prefix, the environmental service and the recycling efficiency are locked after creation.
- **Status:** deactivate / reactivate from the details page. Facilities are never deleted.

## 7. Services — `/app/main-service/list` and `/app/sub-service/list`

- Exactly the System Admin's permissions (see the System Admin guide — Services).
- **Main services:** view + search (which also covers sub-service names) + filters + **export**; create (name, type of service, supported vehicle categories); edit (everything; after the first contract or trip only the type is locked); deactivate / reactivate from the edit page — **deactivating also deactivates every sub-service under it, and reactivating brings those back** (ones that were off on their own before stay off).
- **Sub-services:** the accordion page; create (main service, type, capacities, facilities — optional only for supplying, recycle receipt, skip colour); edit (everything; once used, the main service and the type are locked and capacities can only be added); deactivate / reactivate (not while its main service is deactivated).

## 8. Contractors — `/app/contractor/list`

- Exactly the System Admin's permissions (see the System Admin guide — Contractor management).
- **View** the list (with the four statistic cards) + search + status filter + **export**, and the **details** of any contractor (and download its attachments).
- **Create** a contractor (name + short name are required; the ID is built as `ABC-C0001`) — including creating it deactivated — with its **certified services** (none ticked = all), contract and registration data.
- **Edit** every field except the short name (locked after creation).
- **Status:** **deactivate and reactivate** from the edit page. **Deactivating also deactivates the contractor's users, drivers, vehicles and assets** (except an asset that is in a project); the card shows how many before you save. **Reactivating brings back only what went off with it, with the status it had.** While the contractor is off, nothing of it can be reactivated on its own. There is no delete.
- The driver, vehicle and asset forms offer **Belongs to a Contractor** with a list of the active contractors.

## 9. Client companies — `/app/company/list`

- **Add from an Excel file:** from the add button choose **From a file**: download the template (replace its example row with your data), fill one company per row, upload it, check the preview and add the good rows. Refused rows are shown with their reason and can be downloaded and corrected. The logo and attachments are added from the edit page.
- **View** the list + filter + **export**, and the **details** of any company (and download its attachments).
- **Create** a client company (name + short name are required) — including creating it deactivated. From its edit page you can also pick the **client representative** (one of its active project managers); projects have a **project representative** picker too.
- **Edit** any company data (every field except the short name — it is locked after creation because the company ID is built from it).
- **Status:** **deactivate and reactivate** from the edit page. **Deactivating also deactivates the company's users and projects** (the assets in those projects stay there); the card shows how many before you save. **Reactivating brings back only what went off with it, with the status it had.** While the company is off, none of its users or projects can be reactivated on its own. There is no delete.

## 10. Client projects — `/app/project/list`

- **View** the list (search + company and status filters) + **export**, and the **details** of any project (and its assets table).
- **Create** a project (name + an active client company are required) — its ID is built from the company's short name (`ALN-P0001`).
- **Edit** any data except the company (locked after creation).
- **Status:** **deactivate and reactivate** from the edit page. There is no delete.

## 11. Trips — `/app/trip/list`

Sidebar: **Trips** → List + Add.

- **List:** five counters (awaiting client approval / approved / rejected / completed / cancelled), a server-side table (newest first) with the trip number, date, driver and vehicle with their affiliation, client, project, sub-service, status and PO link; filters (time range, status, client → project, driver, vehicle, affiliations, main → sub-service), search, and **Excel / PDF export** that matches the screen.
- **Create a trip (`/app/trip/add`):** fill in order date and time → client → project → driver → vehicle → main service → sub-service → client approval? → needs a PO? → the PO, then the containers, location, facility and quantity. Each list offers only what fits (active driver, vehicle within the driver's categories, service within the vehicle's category, containers that are free and fit). The PO list opens once the service is chosen and holds the project's POs that include it, each marked *In force* or *Not in force*; under it are all the project's POs by number (no links). When no PO includes the service the form switches to *without PO* by itself. A vehicle with a built-in container or tank takes no external containers. The location is a map link or `lat, lng` and the photo a normal upload (no GPS or camera for staff). The PO quota is deducted when the trip is **completed** (the client's approval alone deducts nothing); with no PO the trip goes without one and the cost is typed. Choosing **No** for client approval records a completed trip directly, with the signatures (no code).
- **Representatives & signatures (the last card of the form):** choose **GCM's representative** (you by default) and **the client's representative** (the project's representative by default). The documents carry the name, signature and stamp of **these two people**, whoever presses the button. When the step completes the trip (no client approval, the final approval, or rejecting the client's objection) each one gets a signature space and a stamp: a saved signature shows by itself with its stamp; otherwise GCM's representative **signs on the screen or you upload an image**, and for the client's you **upload an image**; the operational stamp is optional. *Use a different signature for this trip* replaces the saved one on this trip only. *Save it in my profile* appears only when you chose yourself. If the client already approved the trip, their signature stays as it is. The details show *Completed by* and *Signed for GCM*, and the history says whose signature was used. Changing the representatives after the trip is completed doesn't change its documents. While the trip still has to wait for the client's approval, the chosen person's saved signature and stamp are shown too, on create and on edit, **to look at only**. Your list of GCM representatives holds the active data-entry accounts only; a trip whose representative is the System Admin keeps them until you choose someone else.
- **Edit:** changing date / project / service re-deducts the quota and recomputes the cost; an approved or completed trip keeps its status. Every change is written to the trip history.
- **Final approval, accepting / rejecting the client's objection, cancelling** (cancel gives the quota and containers back) and **reminding the client** are on the details page. Final approval, rejecting the objection and cancelling ask for a **verification code** sent to your email.
- **Share or download the trip's photo:** beside the photo on the details page. **"Share"** opens the device's own share window (phone or computer) with the photo in it: pick WhatsApp, then the person. A computer needs the WhatsApp app installed. **"Download"** beside it saves the photo on your device, named after the trip's number.
- **Trip documents:** a completed trip shows its Delivery Note, Waste Manifest (not for supply trips) and the combined PDF. Each document is **one page**: the text and the spacing get smaller when there are many services (only with several hundred does the rest go on to a continued page). The barcode on the delivery note is the trip number. On the manifest the transporter's representative is **the trip's driver** with their phone number, over the signature and stamp of GCM's representative.
- **Trips table on the details pages:** the vehicle, driver and contractor pages and the **client company, project, main service and sub-service** pages carry a «Trips» card with that one thing's trips (every status), with search, filters (status, time range, and the company / project / driver / service pickers the page doesn't already fix) and Excel / PDF export of the same rows. (The PO's trips table is on the PO page, which you don't have.)

## 12. Notifications — `/app/notifications`

The **bell** in the top bar shows a dot when something is unread and lists the **latest five** notifications (type, sentence, date and time), each linking to the trip (or contract); "Mark all as read" and "View all notifications" are in its menu. The **Notifications page** has a table of all your own notifications (newest first) with a filter by type, a time range and a search box (trip code, contract number, type). They are ordinary notifications, not instant ones — they appear when the page loads or the bell opens. You only ever see your own, and never the person who caused the change.

The notices you get: a trip made by the driver (new, rejected by the client, receipt photo added) and the client's approval of any trip. You get no contract alerts (POs are not yours).

## 13. Reports — `/app/reports`

Sidebar: **Reports**. Nine filters — time range (today, this week, this month, this quarter, this year, or a custom range), client company, project, sub-service, trip approval status, vehicle, driver, subcontractor, recycling facility — drive everything on the page together: the figures (trips, waste in tons and m³, vehicles used, drivers), the charts (trips over the period, trips by status, sub-services by trips and tons) and the **Trips Summary** table with its **Excel** export (No., trip No., client company, project, date, time, delivery note No., waste manifest No., sub-service, container capacity, trip status). The delivery note / manifest numbers are the generated documents' numbers, shown as soon as the trip is completed. A cancelled trip is a row of the summary and counts in the status chart only.

**Sustainability report (PDF):** the "Sustainability report" card on the same page uses the same filters (completed waste trips only — cancelled and supply trips are left out, and the status filter has no effect on it). Pick the **sustainability report** (each sub-service followed by its trips' documents: delivery note and/or waste manifest and/or recycle receipt photo) or the **summary report** (no documents) and press "Prepare report". It is prepared in the background whatever its size — you can close the page — its progress shows in "My reports" under the card, and when it is ready you get a notification and download **one PDF** with numbered pages and a bookmark per letter. It holds: a cover (scope, period, issue date, services, who exported it), a general summary (total waste in kg, solid, sewage in m³, trips, vehicles, drivers, facilities, top sub-service, busiest day and the diversion rate — plus the top week and the weekly quantities table for a whole calendar month), and a letter per sub-service (tonnes, trips, recycled at each facility's efficiency, landfilled, and the diversion rate against the 85% target). The file stays available for 7 days; you can have two reports being prepared at a time.

## 14. Dashboard — `/dashboard`

Shown right after you sign in, and from the sidebar (**Dashboard**). Every figure is counted within the same scope as the page it summarises — every trip and resource of the company, and no PO figure at all (you have no access to POs) — so it never shows more than the lists do; a card you have no permission for simply isn't drawn and the other cards take its place. The current date and time in the top bar (with a calendar icon) are on every page.

- **Welcome card:** "Welcome back" and your name, your role and company under it, and a **"Manage your profile"** link.
- **Today's total trips:** the trips whose **trip date** is today, Riyadh time (every status, cancelled included — not the ones entered today), and the green line under it spreads them over the day's hours (hover any hour).
- **Slider:** turns by itself (pauses under the mouse); move between slides with the dots under it: **Today's trips statistics** (total + completed, client approved, cancelled, awaiting client approval, client issue), then **Drivers** (active / on vacation / account deactivated), **Vehicles** (active / on maintenance / deactivated), **Containers** and **Tanks** (available = active and in no project / in projects = active and inside a project / deactivated / on maintenance). The resource slides say "Across the system".
- **Trips and their statuses — over the last 30 days:** day by day, each of the five statuses a stacked area in its colour (cancelled included); hover a day for its counts, click a status in the legend to hide or show it.
- **Trips and their statuses — over the whole period:** every trip recorded (cancelled included) with the count of each status and its icon, and the **"Completed trips"** gauge = completed ÷ that same total.
- **Main services distribution — across the approved trips:** a donut with each main service's share of the trips **approved by the client or completed** (awaiting the client, rejected by the client and cancelled are left out); it takes the whole row since you have no contracts card.
- **Latest notifications:** your last 10 notifications (date & time, type, details); new ones are marked "New", each opens its page, and "View all notifications" opens the full list.

On wide screens: welcome, today's total and the slider in one row, the two trip cards under them, then the services share, and the notifications last; on smaller screens the cards stack. In Arabic the page runs right-to-left, and it works in light and dark mode.

## 15. What you cannot do (returns 403 or 422)

| | |
|---|---|
| Create a "system_admin" account | ✖ — that option doesn't exist in the form |
| Edit / deactivate / reactivate the **System Admin's own account** | ✖ — nobody can touch it |
| Anything related to Contracts (PO) | ✖ — no Purchase Orders menu, the "Contracts" section and card are hidden on the company and project pages (the list column shows `—`), the export column is blank, and `/app/po/*` and `/api/v1/purchase-orders` return 403 — the FRD gives Data Entry no access to POs, not even to read them |
| Roles & permissions / Companies management | ✖ |

## 16. Features available now

Users and Drivers: view/create/edit + every account status (on vacation/deactivate/reactivate) except the System Admin's own account.
Vehicles, Assets, Intermediate facilities and Services (main and sub): full CRUD including deactivate/reactivate + export. The embedded container in the vehicle form works.
Contractors, client companies and client projects: full CRUD including deactivate/reactivate + export. Adding client companies from an Excel file. Inserting an asset into a project works.
Purchase orders are not visible to Data Entry at all (the FRD keeps them with the System Admin; the Auditor may view them).
Deferred: "on a trip" column for vehicles (Week 7), taking an asset out of a project (with trips).
Dashboard: welcome, today's total trips, the slider of today's trips and the resources, the 30-day chart, the whole-period total and completed percent, the services share and the latest notifications — without the contracts card.
