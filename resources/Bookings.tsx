import { QRCodeSVG } from "qrcode.react";
import { api, date, go, money, Run, when } from "./api";
import { useEffect, useState } from "react";
type Booking = {
  id: number;
  name: string;
  venue: string;
  state: string;
  token: string | null;
  checked_at: string | null;
  starts_at: string;
  cancel_at: string;
  timezone: string;
  expires_at: string | null;
  offered_at: string | null;
  price: number;
  amount: number | null;
  payment: string | null;
  refund: string | null;
};
type Order = {
  key: string;
  order_id: string;
  amount: number;
  currency: string;
};
declare global {
  interface Window {
    Razorpay: new (
      options: Order & {
        name: string;
        handler: (data: unknown) => void;
        modal: { ondismiss: () => void };
      },
    ) => { open: () => void };
  }
}
async function checkout(id: number) {
  const options = await api<Order>("bookings/" + id + "/order", {});
  if (!window.Razorpay)
    await new Promise<void>((resolve, reject) => {
      const script = document.createElement("script");
      script.src = "https://checkout.razorpay.com/v1/checkout.js";
      script.onload = () => resolve();
      script.onerror = () => reject(Error("Unable to load test checkout."));
      document.head.appendChild(script);
    });
  await new Promise<void>((resolve, reject) =>
    new window.Razorpay({
      ...options,
      name: "SlotLedger · Test mode",
      handler: (data) =>
        api("bookings/" + id + "/verify", data).then(() => resolve(), reject),
      modal: { ondismiss: resolve },
    }).open(),
  );
}
export function Bookings({
  items,
  id,
  run,
  offset,
}: {
  items: Booking[];
  id: string;
  run: Run;
  offset: number;
}) {
  const [now, tick] = useState(Date.now() + offset);
  useEffect(() => {
    const timer = setInterval(() => tick(Date.now() + offset), 1000);
    return () => clearInterval(timer);
  }, [offset]);
  if (id) {
    const b = items.find((b) => b.id === Number(id));
    if (!b?.token) return <p>Ticket unavailable.</p>;
    return (
      <div className="panel form ticket">
        <h1>{b.name}</h1>
        <p>
          {when(b.starts_at, b.timezone)} · {b.timezone}
          <br />
          {b.venue}
        </p>
        <QRCodeSVG
          value={b.token}
          size={234}
          title="Admission ticket"
          marginSize={3}
        />
        <b>{b.checked_at ? "Checked in" : "Ticket #" + b.id}</b>
        <code>{b.token}</code>
        <a href="#bookings" className="link">
          All registrations
        </a>
      </div>
    );
  }
  return (
    <>
      <div className="heading">
        <h1>My registrations</h1>
        <button className="secondary" onClick={() => run(async () => {})}>
          Refresh
        </button>
      </div>
      {!items.length && (
        <div className="empty">
          <h3>No registrations yet</h3>
          <a className="link" href="#home">
            Browse events
          </a>
        </div>
      )}
      <div className="gridlist">
        {items.map((b) => {
          const remaining = b.expires_at
            ? Math.max(
                0,
                Math.ceil((date(b.expires_at).getTime() - now) / 1000),
              )
            : 0;
          const path = "bookings/" + b.id;
          return (
            <article key={b.id} className="panel stack">
              <strong>
                {b.state === "held"
                  ? remaining
                    ? (b.offered_at ? "Waiting list offer" : "Reserved") +
                      " · " +
                      Math.floor(remaining / 60) +
                      ":" +
                      String(remaining % 60).padStart(2, "0")
                    : "Hold ended · refresh status"
                  : b.state}
              </strong>
              <h3>{b.name}</h3>
              <p>
                {when(b.starts_at, b.timezone)} · {b.timezone}
                <br />
                {b.venue}
              </p>
              {b.price > 0 && (
                <div>
                  {money(b.amount ?? b.price)} · Test mode
                  <br />
                  Payment · {b.payment ?? "No attempt"}
                  {b.refund && <p>Refund · {b.refund}</p>}
                </div>
              )}
              {b.state === "held" && remaining > 0 && (
                <button
                  onClick={() =>
                    run(() =>
                      b.price ? checkout(b.id) : api(path + "/confirm", {}),
                    )
                  }
                >
                  {b.price ? "Pay in test mode" : "Confirm free place"}
                </button>
              )}
              {b.token && (
                <button onClick={() => go("ticket/" + b.id)}>
                  View ticket
                </button>
              )}
              {(b.state === "waiting" ||
                (b.state === "held" && remaining > 0) ||
                (b.state === "confirmed" &&
                  !b.checked_at &&
                  date(b.cancel_at).getTime() > now)) && (
                <button
                  className="secondary"
                  onClick={() => {
                    if (confirm("Release this place?"))
                      run(() => api(path, {}, "DELETE"));
                  }}
                >
                  {b.state === "waiting"
                    ? "Leave waiting list"
                    : "Cancel registration"}
                </button>
              )}
            </article>
          );
        })}
      </div>
    </>
  );
}
