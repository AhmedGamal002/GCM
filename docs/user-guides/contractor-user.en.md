# User Guide — Contractor User

> Arabic version: [`contractor-user.ar.md`](contractor-user.ar.md) · Last updated: FRD V01.14 §6 (contractor user pages)

A Contractor User is an account of a **contractor company** (a subcontractor that supplies GCM with drivers, vehicles and containers). The role **only views and exports** — and only the records of **its own contractor**. It never creates, edits or changes the status of anything.

---

## What you see in the sidebar

Dashboard, **Users**, **Drivers**, **Vehicles**, **Assets** — each with its **List** only. There is no "Add", no Categories / Capacities, and nothing about other contractors, client companies, projects, facilities or services.

## 1. Sign in and profile

- `/login` with email + password.
- **How long a sign-in lasts:** counted from the moment you sign in, even while you are working. Normally one full day; the System Admin sets it. Ten minutes before the end a notice shows at the bottom of every page. If the time runs out while you are filling in a form, sign in from the new tab the notice opens and come back: what you typed is still there.
- **My Profile**: change your profile photo and your password (current password first). No signature or stamp images for this role.

## 2. Users — `/app/user/list`

- **View** your contractor's **drivers** and your contractor's **other users** (your own account is not listed).
- Filter by role (Contractor User / Driver), by status, and search by name, email or ID.
- **Export** the list (Excel / PDF) — exactly the rows you see.
- Open an account's details; opening an account outside your contractor is refused.

## 3. Drivers — `/app/driver/list`

- **View** your contractor's drivers with the stat cards (available / on vacation / deactivated) and the **Documents Status** column.
- Open a driver's details: their data, documents (residence, licence, operating licence, insurance) and entry permits, with the time-left bars.
- **Export** the list (Excel / PDF).

## 4. Vehicles — `/app/vehicle/list`

- **View** your contractor's vehicles with the status and category cards, filters (category / status / documents status) and search.
- Open a vehicle's details: photos, documents, entry permits.
- **Export** the list (Excel / PDF).

## 5. Assets — `/app/asset/list`

- **View** your contractor's assets (containers and tanks) with the cards, filters (type / availability) and search.
- Open an asset's details (including the project it is in, when it is placed in one).
- **Export** the list (Excel / PDF).

---

## 6. Trips — `/app/contractor-trip/list`

Sidebar: **Trips** → List. **View and export only.**

- **Whose trips:** the trips whose **driver, vehicle or any container / tank** (going or returning) belongs to your contractor. Another contractor's trip is a 404.
- **List:** five counters, a table with the trip number, date, driver and vehicle with their affiliation, client, project, sub-service, status and PO link (*linked / not linked* — no number), filters (time range, status, affiliations), search and **Excel / PDF export** of what's on screen.
- **Details:** the trip data as it is — **no costs, PO number, history or photos** — and, once the trip is completed, the **Delivery Note** only (no waste manifest or combined PDF).

## 7. Notifications — `/app/notifications`

The **bell** in the top bar shows a dot when something is unread and lists the **latest five** notifications (type, sentence, date and time), each linking to the trip (or contract); "Mark all as read" and "View all notifications" are in its menu. The **Notifications page** has a table of all your own notifications (newest first) with a filter by type, a time range and a search box (trip code, contract number, type). They are ordinary notifications, not instant ones — they appear when the page loads or the bell opens. You only ever see your own, and never the person who caused the change.

The notices you get — for trips whose driver, vehicle or a container is your contractor's: a new trip awaiting the client's approval, a trip finally approved, and a cancelled trip. A notice opens the trip's page.

## 8. Dashboard — `/dashboard`

Shown right after you sign in, and from the sidebar (**Dashboard**). Every figure is counted within the same scope as the page it summarises — the trips one of your contractor's drivers, vehicles or containers / tanks took part in, your contractor's resources only, and no POs — so it never shows more than the lists do; a card you have no permission for simply isn't drawn and the other cards take its place. The current date and time in the top bar (with a calendar icon) are on every page.

- **Welcome card:** "Welcome back" and your name, your role and company under it, and a **"Manage your profile"** link.
- **Today's total trips:** the trips whose **trip date** is today, Riyadh time (every status, cancelled included — not the ones entered today), and the green line under it spreads them over the day's hours (hover any hour).
- **Slider:** turns by itself (pauses under the mouse); move between slides with the dots under it: **Today's trips statistics** (total + completed, client approved, cancelled, awaiting client approval, client issue), then **Drivers** (active / on vacation / account deactivated), **Vehicles** (active / on maintenance / deactivated), **Containers** and **Tanks** (available = active and in no project / in projects = active and inside a project / deactivated / on maintenance). The resource slides say **"Across your company"**: your contractor's resources only.
- **Trips and their statuses — over the last 30 days:** day by day, each of the five statuses a stacked area in its colour (cancelled included); hover a day for its counts, click a status in the legend to hide or show it.
- **Trips and their statuses — over the whole period:** every trip recorded (cancelled included) with the count of each status and its icon, and the **"Completed trips"** gauge = completed ÷ that same total.
- **Main services distribution — across the approved trips:** a donut with each main service's share of the trips **approved by the client or completed** (awaiting the client, rejected by the client and cancelled are left out); it takes the whole row since you have no contracts card.
- **Latest notifications:** your last 10 notifications (date & time, type, details); new ones are marked "New", each opens its page, and "View all notifications" opens the full list.

On wide screens: welcome, today's total and the slider in one row, the two trip cards under them, then the services share, and the notifications last; on smaller screens the cards stack. In Arabic the page runs right-to-left, and it works in light and dark mode.

## What you cannot do

- Create, edit or change the status of any user, driver, vehicle or asset (there are no buttons, and the server refuses the request).
- See another contractor's records, GCM's own drivers / vehicles / assets, or any client account.
- Open settings, contractors, companies, projects, services or facilities.

## Features available now

| Feature | Available |
|---|:---:|
| Sign in + profile (photo, password) | ✅ |
| Users: your contractor's drivers + users (view / export) | ✅ |
| Drivers: view + documents + export | ✅ |
| Vehicles: view + documents + export | ✅ |
| Assets (containers / tanks): view + export | ✅ |
| Trips: table + trip data + delivery note (view / export) | ✅ |
| Notifications: bell + page for your contractor's trips | ✅ |
| Dashboard: your contractor's trips and resources ("Across your company") + latest notifications | ✅ |
