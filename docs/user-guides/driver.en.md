# User Guide — Driver

> Arabic version: [`driver.ar.md`](driver.ar.md) · Last updated: 2026-12-23

A driver account is created by the System Admin (from the Drivers page) and includes residence, licenses, insurance, entry permits, and a default vehicle.

---

## Current state on the web

The driver uses the web pages (mobile-first) — a native mobile app comes in a later phase. When they sign in at `/login`:

- **Sidebar shows Dashboard, Statistics and Trips.** (Users / Vehicles / Drivers / Assets and the whole template scaffold are **hidden**.)
- If they try to open any other page manually (e.g. `/app/user/list`) it returns 403 and the table shows "You don't have permission to view this data."
- They **can use the Profile** (My Profile): change their profile photo **and their own password** (the "Security" tab). Name and email are read-only and are changed by the System Admin or Data Entry.
- **How long a sign-in lasts:** counted from signing in, normally one full day (the System Admin sets it). A notice shows ten minutes before the end. If the time runs out while they record a trip, they sign in from the new tab and come back: what they entered is still there.
- They can read the roles list (reference data) — with no practical effect for them.

## Home — `/dashboard`

Shown right after you sign in, and from the sidebar (**Dashboard**). It has two things only:

- **Welcome card:** "Welcome back", your name and role, the "Manage your profile" link, and the **"Add a new trip"** button (truck illustration) that opens the trip form straight away.
- **Today's trips:** a table of your trips **dated today** (Saudi time), newest first, with a search box. Click the trip number or the eye to open its details. With none it says "No trips today." — all your earlier trips are in Trips → List.

The current date and time in the top bar (with a calendar icon) are on every page.

## Statistics — `/app/driver-statistics`

From the sidebar: **Statistics**. Every figure counts your own trips only.

- **Today's trips statistics:** a full-width card with today's total and the count of each status (completed, client approved, cancelled, awaiting client approval, client issue).
- **Trips and their statuses — over the last 30 days:** day by day, each of the five statuses a stacked area in its colour (cancelled included); hover a day for its counts, click a status in the legend to hide or show it.
- **Trips and their statuses — over the whole period:** every trip recorded (cancelled included) with the count of each status and its icon, and the **"Completed trips"** gauge = completed ÷ that same total.
- **Main services distribution — across the approved trips:** a donut with each main service's share of the trips **approved by the client or completed** (awaiting the client, rejected by the client and cancelled are left out).
- **Latest notifications:** your last 10 notifications (date & time, type, details); new ones are marked "New", each opens its page, and "View all notifications" opens the full list.

On a phone the cards stack. In Arabic the page runs right-to-left, and it works in light and dark mode.

## Trips — `/app/driver-trip/list`

Sidebar: **Trips** → List + Add.

- **My trips:** only your own trips, newest first, with a status filter and search. The details page has no costs, PO number or history.
- **Create a trip (`/app/driver-trip/add`):** the form takes a **live location and a live photo only** — no gallery and no typed location. The *Create* button stays disabled until both are captured (the browser asks for camera and location permission; HTTPS is required). Your name is shown as the driver, and your default vehicle is picked for you; the lists offer only what fits it. **Choose the project and the vehicle before the photo:** the project name, the plate number, the date and the time are written on the photo itself with the GCM logo, and changing the project or the vehicle afterwards means taking it again. The location is not written on the photo; it is saved with the trip as a map link. The main services list has every service that fits the vehicle, even one with no PO in the project (the trip is then recorded *without PO*). The trip starts as *awaiting client approval*, with a number like `ALN-T0001`, and the PO quota is deducted once the trip is completed.
- **Share the trip's photo:** the **"Share"** button beside the photo on the trip details. On a phone it opens the phone's own share list: pick WhatsApp (or any app) and send the photo itself. On a computer there are two buttons: "Share" opens the device's own share window with the photo, and "WhatsApp Web" copies the photo and opens it: choose the chat and press Ctrl+V. If the browser blocks copying, the photo is downloaded for you to attach.
- **Delivery note:** opens from the trip details once the trip is completed (before that, a preview of the layout only).
- **Recycle receipt photo:** add or replace it on the trip details until the trip is completed.
- You can't edit a trip after creating it, and there is no export.

## Notifications — `/app/notifications`

The **bell** in the top bar shows a dot when something is unread and lists the **latest five** notifications (type, sentence, date and time), each linking to the trip (or contract); "Mark all as read" and "View all notifications" are in its menu. The **Notifications page** has a table of all your own notifications (newest first) with a filter by type, a time range and a search box (trip code, contract number, type). They are ordinary notifications, not instant ones — they appear when the page loads or the bell opens. You only ever see your own, and never the person who caused the change.

The driver is not a recipient of notices; the bell and the page show an empty state.

## What they cannot do

- Any access to vehicle, driver, asset, or user data.
- Edit their own driver data (residence/licenses/insurance/default vehicle) — that is edited by the System Admin only, from the driver-edit page.

## Features available now

| Available | Deferred |
|---|---|
| Sign in + home (the "Add a new trip" button + today's trips) + statistics + Profile (photo + password) + Trips (my trips, create with live location + photo, sharing the photo, delivery note, recycle receipt photo) | A native mobile app (the web pages are mobile-first) |
