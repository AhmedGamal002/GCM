# User Guide — Auditor

> Arabic version: [`auditor.ar.md`](auditor.ar.md) · Last updated: FRD V01.14 review

The Auditor is a **read-only** role over every page in the system: view and export, no creating, editing, or status changes. The one exception: changing their **own password** from the profile page.

---

## What you see in the sidebar

Dashboard, then an **Accounts** section (Users · Drivers), a **Fleet & Assets** section (Vehicles · Assets, with Capacities), an **Operations** section (Facilities · Services · Contractors — the lists only, no "Add") and a **Clients & Projects** section (Client Companies). Any other link is hidden — manual access returns "You don't have permission to view this data."

## 1. Sign in and profile

- `/login` with email + password.
- **How long a sign-in lasts:** counted from the moment you sign in, even while you are working. Normally one full day; the System Admin sets it. Ten minutes before the end a notice shows at the bottom of every page. If the time runs out while you are filling in a form, sign in from the new tab the notice opens and come back: what you typed is still there.
- **My Profile**: change your profile photo, **and your password too** (the "Security" tab — you enter your current password first). You can also upload your own **signature image and operational stamp image** (optional, PNG/JPG, max 2 MB). Name and email stay read-only.

## 2. Users — `/app/user/list`

- **View** the list of GCM staff accounts + **export** (Excel / PDF).
- **View details** of any account — client accounts (company, projects, signature/stamp images) and contractor users (their contractor) included.
- **Not allowed:** the "Add User" button won't open a working form, and there are no edit or status-change controls.

## 3. Drivers — `/app/driver/list`

- **View** the full list + stat cards + filters + **export**.
- **View details** of any driver (their data, documents, permits).
- **Not allowed:** any create or edit.

## 4. Vehicles — `/app/vehicle/list`

- **View** the full list + stat cards + all filters (category / status / affiliation) + search.
- **View details** of any vehicle (its data, photos, documents, permits).
- **Export** the list (Excel / PDF) — with the applied filters.
- **Not allowed:** the "Add Vehicle" button isn't present, and there are no edit or status-change buttons.

## 5. Assets — `/app/asset/list`

- **View** the list + stat cards (containers and tanks) + filters + **export**.
- **View details** of any asset (including "in a project" + the project name when it is in one).
- **Assets capacities** (`/app/asset-category/list`): view and export only — no create, no edit. The eye icon opens a **details page** (client add-on) with a table of the assets carrying that capacity.
- **Not allowed:** any create, edit, or status change.

## 6. Intermediate facilities — `/app/facility/list`

- **View** the list (with each facility's **ID**) + stat cards + search + filters + **export**, and the **details** of any facility (including the contract attachment download).
- **Not allowed:** the "Create new facility" button, the edit icon and the status card aren't shown, and any create / edit / status change returns 403.

## 7. Services — `/app/main-service/list` and `/app/sub-service/list`

- **View** the main services list (search + type and status filters) + **export**, the sub-services accordion page, and the details of any main service or sub-service.
- **Not allowed:** creating, editing or deactivating — the create buttons, edit icons and the Edit button are not shown, and any attempt through the API returns 403.

## 8. Contractors — `/app/contractor/list`

- **View** the list (with the four statistic cards) + search + filter + **export**, and the **details** of any contractor (and download its attachments).
- The driver, vehicle and asset lists and details show the contractor's name in the affiliation column, and filter by it.
- **Not allowed:** creating, editing or deactivating (the "Add" link is not shown in the sidebar, and the edit icon / button are hidden).

## 9. Client companies — `/app/company/list`

- **View** the list + filter + **export**, and the **details** of any company (and download its attachments).
- **Not allowed:** creating, editing or deactivating (the "Add" link is not shown in the sidebar).

## 10. Client projects — `/app/project/list`

- **View** the list (search + company and status filters) + **export**, and the **details** of any project (and its assets table, with export).
- **Not allowed:** creating, editing or deactivating; the "Add" link, the edit icon and the "Insert asset into project" button are not shown.

## 11. Purchase orders — `/app/po/list`

- **View** the list (cards, search, company / project / time-range / items-status / account-status filters), the **details** of any purchase order (its services and the bars of what is left of each part) and **export** (Excel/PDF), and download its attachment. The company and project pages also show a **Contracts** section.
- **Not allowed:** creating, editing, deactivating; the "Add" link and the edit icon are not shown.

## 12. Trips — `/app/trip/list`

Sidebar: **Trips** → List.

- **List:** five counters (awaiting client approval / approved / rejected / completed / cancelled), a server-side table (newest first) with the trip number, date, driver and vehicle with their affiliation, client, project, sub-service, status and PO link; filters (time range, status, client → project, driver, vehicle, affiliations, main → sub-service), search, and **Excel / PDF export** that matches the screen.
- **Details:** the full trip data and its history, with **no action buttons** (view only).
- **Share or download the trip's photo:** beside the photo on the details page. **"Share"** opens the device's own share window (phone or computer) with the photo in it: pick WhatsApp, then the person. A computer needs the WhatsApp app installed. **"Download"** beside it saves the photo on your device, named after the trip's number.
- **Trip documents:** a completed trip shows its Delivery Note, Waste Manifest (not for supply trips) and the combined PDF. Each document is **one page**: the text and the spacing get smaller when there are many services (only with several hundred does the rest go on to a continued page). The barcode on the delivery note is the trip number. On the manifest the transporter's representative is **the trip's driver** with their phone number, over the signature and stamp of GCM's representative.
- **Trips table on the details pages (view and export):** the vehicle, driver and contractor pages and the **client company, project, main service, sub-service and PO** pages carry a «Trips» card with that one thing's trips (every status), with search, filters (status, time range, and the company / project / driver / service pickers the page doesn't already fix) and Excel / PDF export of the same rows. The PO's table lists every trip recorded on its items, including those not completed yet or cancelled, so it can show more than the «Trips of this contract» card (which counts completed trips only).

## 13. Notifications — `/app/notifications`

The **bell** in the top bar shows a dot when something is unread and lists the **latest five** notifications (type, sentence, date and time), each linking to the trip (or contract); "Mark all as read" and "View all notifications" are in its menu. The **Notifications page** has a table of all your own notifications (newest first) with a filter by type, a time range and a search box (trip code, contract number, type). They are ordinary notifications, not instant ones — they appear when the page loads or the bell opens. You only ever see your own, and never the person who caused the change.

The Auditor is not a recipient of notices (the FRD names none), but the bell and the page are there and show an empty state.

## 14. Reports — `/app/reports`

Sidebar: **Reports**. Nine filters — time range (today, this week, this month, this quarter, this year, or a custom range), client company, project, sub-service, trip approval status, vehicle, driver, subcontractor, recycling facility — drive everything on the page together: the figures (trips, waste in tons and m³, vehicles used, drivers), the charts (trips over the period, trips by status, sub-services by trips and tons) and the **Trips Summary** table with its **Excel** export (No., trip No., client company, project, date, time, delivery note No., waste manifest No., sub-service, container capacity, trip status). The delivery note / manifest numbers are the generated documents' numbers, shown as soon as the trip is completed. A cancelled trip is a row of the summary and counts in the status chart only.

**Sustainability report (PDF):** the "Sustainability report" card on the same page uses the same filters (completed waste trips only — cancelled and supply trips are left out, and the status filter has no effect on it). Pick the **sustainability report** (each sub-service followed by its trips' documents: delivery note and/or waste manifest and/or recycle receipt photo) or the **summary report** (no documents) and press "Prepare report". It is prepared in the background whatever its size — you can close the page — its progress shows in "My reports" under the card, and when it is ready you get a notification and download **one PDF** with numbered pages and a bookmark per letter. It holds: a cover (scope, period, issue date, services, who exported it), a general summary (total waste in kg, solid, sewage in m³, trips, vehicles, drivers, facilities, top sub-service, busiest day and the diversion rate — plus the top week and the weekly quantities table for a whole calendar month), and a letter per sub-service (tonnes, trips, recycled at each facility's efficiency, landfilled, and the diversion rate against the 85% target). The file stays available for 7 days; you can have two reports being prepared at a time.

## 15. Dashboard — `/dashboard`

Shown right after you sign in, and from the sidebar (**Dashboard**). Every figure is counted within the same scope as the page it summarises — every trip, resource and PO of the company, view only — so it never shows more than the lists do; a card you have no permission for simply isn't drawn and the other cards take its place. The current date and time in the top bar (with a calendar icon) are on every page.

- **Welcome card:** "Welcome back" and your name, your role and company under it, and a **"Manage your profile"** link.
- **Today's total trips:** the trips whose **trip date** is today, Riyadh time (every status, cancelled included — not the ones entered today), and the green line under it spreads them over the day's hours (hover any hour).
- **Slider:** turns by itself (pauses under the mouse); move between slides with the dots under it: **Today's trips statistics** (total + completed, client approved, cancelled, awaiting client approval, client issue), then **Drivers** (active / on vacation / account deactivated), **Vehicles** (active / on maintenance / deactivated), **Containers** and **Tanks** (available = active and in no project / in projects = active and inside a project / deactivated / on maintenance). The resource slides say "Across the system".
- **Trips and their statuses — over the last 30 days:** day by day, each of the five statuses a stacked area in its colour (cancelled included); hover a day for its counts, click a status in the legend to hide or show it.
- **Trips and their statuses — over the whole period:** every trip recorded (cancelled included) with the count of each status and its icon, and the **"Completed trips"** gauge = completed ÷ that same total.
- **Contracts statistics:** the number of **active** purchase orders across the company and their total cost (the sum of their maximums — the same as the "total cost" card on the PO page), then **in force**, **about to run out** (by each item's own alert percent) and **ended** (fully exhausted) — each with its count, its cost and a bar for its share of the total. A deactivated PO is not counted.
- **Main services distribution — across the approved trips:** a donut with each main service's share of the trips **approved by the client or completed** (awaiting the client, rejected by the client and cancelled are left out).
- **Latest notifications:** your last 10 notifications (date & time, type, details); new ones are marked "New", each opens its page, and "View all notifications" opens the full list.

Exactly the System Admin's dashboard, with no add or edit button anywhere.

On wide screens: welcome, today's total and the slider in one row, the two trip cards under them, then contracts and services, and the notifications last; on smaller screens the cards stack. In Arabic the page runs right-to-left, and it works in light and dark mode.

## 16. What you cannot do (returns 403)

- Create, edit, or deactivate any user / driver / vehicle / asset / facility / service / company / project / category, or insert an asset into a project.
- Change your name or email on the profile page.
- Manage roles & permissions / tenants.

## 17. Features available now

Full view + export across every built module (Users, Drivers, Vehicles, Assets, Intermediate facilities, Main & sub-services, Contractors, Client companies, Client projects, Purchase orders, and asset capacities) — was limited to vehicles and assets only before the FRD V01.14 upgrade. Self-service password change works from the profile page.
The full dashboard, as the System Admin's (view): welcome, today's total trips, the slider of today's trips and the resources, the 30-day chart, the total and completed percent, POs by count and cost, the services share and the latest notifications.
