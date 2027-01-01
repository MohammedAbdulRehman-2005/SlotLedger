# SlotLedger

**Event registration with seat holds, a FIFO waiting list and QR check-in.**

[Website](https://slotledger-psi.vercel.app) · [API health](https://slotledger-api.onrender.com/health) · [Database readiness](https://slotledger-api.onrender.com/ready)

> **Hosted preview** — Registration is open. Free hosting can take a minute to wake up. Payments use Razorpay Test Mode only.

## What happens when two people want the last seat?

SlotLedger locks the event’s inventory row before allocating a seat. The first successful reservation gets a temporary hold. If the next person opts into the waiting list, they keep their place in line. When a hold expires or a booking is cancelled, the next eligible person gets an offer.

| Role | What you can do |
| --- | --- |
| Attendee | Search events, reserve a seat, join a waiting list, view a QR ticket and cancel before the cutoff. |
| Organizer | Save drafts, publish events, set capacity and price, review attendance, export registrations and check in tickets. |
| Administrator | Review organizer requests, manage account access and investigate payment or refund exceptions. |

To host, sign in and choose **Host an event → Request organizer access**. After approval, open **Organizer → Create event**. Enter times in UTC and choose the display timezone. A price of 0 is free. A price of 100 paise represents ₹1 in Test Mode.

## How booking integrity works

- [Seat allocation](app/Seats.php) serializes inventory changes per event. A full event can accept concurrent waiting-list entries under shared locks.
- [Database constraints](database/migrations) limit active bookings to one per user and event. A request nonce makes a repeated booking request return the original booking.
- [Payment reconciliation](app/Payments.php) checks provider records before issuing a ticket. External requests run outside inventory transactions. Late captures enter the refund workflow.
- [Webhook handling](app/Http/PaymentController.php) verifies the signature over the original request body and deduplicates provider event IDs.
- [Admission](app/Http/Reports.php) checks event ownership and rejects revoked or previously scanned tickets.

## Architecture

```mermaid
flowchart LR
    Browser --> UI[React + TypeScript on Vercel]
    UI -->|/api| API[Laravel 13 on Render]
    API --> DB[(MySQL 8.4 InnoDB)]
    Worker[Queue worker and scheduler] --> DB
    API --> RP[Razorpay Test Mode]
    Worker --> RP
    RP -->|Signed webhooks| API
```

The diagram shows the hosted deployment. The [Vercel build](scripts/vercel.mjs) forwards API requests through the frontend origin. The [Render container](Dockerfile.render) runs PHP 8.4 and Apache. The worker and scheduler run while the service is awake. Free-tier sleep can delay expiry sweeps and reconciliation.

## Build the frontend

Use Node.js 24 or newer and npm from the repository root.

```sh
npm ci
npm run build
node scripts/vercel.mjs
```

The build type-checks the React application and writes the Vercel Build Output API files to `.vercel/output`. Without `RENDER_API_ORIGIN`, the frontend displays the offline preview. Set it to the HTTPS Render origin without a trailing slash to enable the API proxy.

## Deploy the API

This branch is a deployment snapshot. It excludes local databases, test fixtures, credentials and raw benchmark reports.

1. Review [render.yaml](render.yaml) and [the startup script](scripts/render-start.sh). Use a dedicated MySQL 8.4 database with InnoDB, TLS and persistent storage.
2. Set the HTTPS frontend URL as `APP_URL`. Supply a fresh, stable `APP_KEY`, database credentials and the trusted CA path through Render. Keep debug mode off and secure cookies enabled.
3. Keep `LEDGER_MAINTENANCE=true` until configuration is complete. Once disabled, startup runs the migrations. Verify that `/ready` returns HTTP 200 and that `/api/session` works through Vercel.
4. Use a trusted server console to grant the first administrator role to a verified registered account. Approve subsequent organizers in **Admin → Organizer requests**.

Keep API secrets on the server. For test checkout, configure a Razorpay test key pair and a separate webhook secret. Point the provider at the Render endpoint `/hooks/razorpay`. Verify capture, cancellation, refund and signed deliveries before opening paid events.

## Verification

The isolated local suite passed 13 tests with 109 assertions. The browser workflow covered organizer approval, event publication, booking, waiting-list promotion, ticket check-in and cancellation.

In a local 100-client contention run with 20 places remaining, 20 requests received holds and 80 joined the waiting list. The run recorded no overselling or duplicate active bookings. These results describe the local MySQL stack. The hosted API passed registration, organizer approval, draft privacy, duplicate reservation and waiting-list promotion checks.
