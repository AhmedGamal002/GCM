# User Guide — Driver

> Arabic version: [`driver.ar.md`](driver.ar.md) · Last updated: end of Week 3

A driver account is created by the System Admin (from the Drivers page) and includes residence, licenses, insurance, entry permits, and a default vehicle.

---

## Current state on the web

The driver uses the web pages (mobile-first) — a native mobile app comes in a later phase. When they sign in at `/login`:

- **Sidebar shows Dashboard and Trips.** (Users / Vehicles / Drivers / Assets and the whole template scaffold are **hidden**.)
- If they try to open any other page manually (e.g. `/app/user/list`) it returns 403 and the table shows "You don't have permission to view this data."
- They **can use the Profile** (My Profile): change their profile photo **and their own password** (the "Security" tab). Name and email are read-only and are changed by the System Admin or Data Entry.
- **How long a sign-in lasts:** one full day from signing in. A notice shows ten minutes before the end. If the time runs out while they record a trip, they sign in from the new tab and come back: what they entered is still there.
- They can read the roles list (reference data) — with no practical effect for them.

## Dashboard — `/dashboard`

Shown right after you sign in, and from the sidebar (**Dashboard**). Every figure is counted within the same scope as the page it summarises — your own trips only, with no resources or POs — so it never shows more than the lists do; a card you have no permission for simply isn't drawn and the other cards take its place. The current date and time in the top bar (with a calendar icon) are on every page.

- **Welcome card (wide):** "Welcome back", your name and role, the "Manage your profile" link, and the **"Add a new trip"** button (truck illustration) that opens the trip form straight away.
- **Today's trips statistics:** a single slide (no dots) with today's total and the count of each status (completed, client approved, cancelled, awaiting client approval, client issue).
- **Trips and their statuses — over the last 30 days:** day by day, each of the five statuses a stacked area in its colour (cancelled included); hover a day for its counts, click a status in the legend to hide or show it.
- **Trips and their statuses — over the whole period:** every trip recorded (cancelled included) with the count of each status and its icon, and the **"Completed trips"** gauge = completed ÷ that same total.
- **Main services distribution — across the approved trips:** a donut with each main service's share of the trips **approved by the client or completed** (awaiting the client, rejected by the client and cancelled are left out); it takes the whole row since you have no contracts card.
- **Latest notifications:** your last 10 notifications (date & time, type, details); new ones are marked "New", each opens its page, and "View all notifications" opens the full list.

You have no "Today's total trips" card, no resource slides and no contracts card, so the welcome card takes their place.

On wide screens: welcome and the slider in one row, the two trip cards under them, then the services share, and the notifications last; on smaller screens the cards stack. In Arabic the page runs right-to-left, and it works in light and dark mode.

## Trips — `/app/driver-trip/list`

Sidebar: **Trips** → List + Add.

- **My trips:** only your own trips, newest first, with a status filter and search. The details page has no costs, PO number or history.
- **Create a trip (`/app/driver-trip/add`):** the form takes a **live location and a live photo only** — no gallery and no typed location. The *Create* button stays disabled until both are captured (the browser asks for camera and location permission; HTTPS is required). Your name is shown as the driver, and your default vehicle is picked for you; the lists offer only what fits it, and the main services list has every service that fits the vehicle, even one with no PO in the project (the trip is then recorded *without PO*). The trip starts as *awaiting client approval*, with a number like `ALN-T0001`, and the PO quota is deducted once the trip is completed.
- **Recycle receipt photo:** add or replace it on the trip details until the trip is completed.
- You can't edit a trip after creating it, and there is no export.

## Notifications — `/app/notifications`

The **bell** in the top bar shows a dot when something is unread and lists the **latest five** notifications (type, sentence, date and time), each linking to the trip (or contract); "Mark all as read" and "View all notifications" are in its menu. The **Notifications page** has a table of all your own notifications (newest first) with a filter by type, a time range and a search box (trip code, contract number, type). They are ordinary notifications, not instant ones — they appear when the page loads or the bell opens. You only ever see your own, and never the person who caused the change.

The driver is not a recipient of notices; the bell and the page show an empty state.

## What they cannot do

- Any access to vehicle, driver, asset, or user data.
- Edit their own driver data (residence/licenses/insurance/default vehicle) — that is edited by the System Admin only, from the driver-edit page.

## Features available now (Week 7)

| Available | Deferred |
|---|---|
| Sign in + dashboard (their trips + the "Add a new trip" button) + Profile (photo + password) + Trips (my trips, create with live location + photo, recycle receipt photo) | A native mobile app (the web pages are mobile-first) |
