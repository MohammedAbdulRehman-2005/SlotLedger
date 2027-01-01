import { useState } from "react";
import { api, date, EventData, go, money, Run, when } from "./api";
import { MapPin, Search, ArrowUpRight, CalendarDays } from "lucide-react";
export function Editor({ event, run }: { event?: EventData; run: Run }) {
  const [price, setPrice] = useState(event?.price ?? 0);
  const initial = new Date();
  initial.setUTCMinutes(0, 0, 0);
  const hours = {
    opens_at: 0,
    closes_at: 167,
    starts_at: 168,
    ends_at: 170,
    cancel_at: 144,
  };
  return (
    <form
      className="panel form"
      onSubmit={(e) => {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(e.currentTarget));
        for (const k of [
          "starts_at",
          "ends_at",
          "opens_at",
          "closes_at",
          "cancel_at",
        ])
          data[k] = String(data[k]).replace("T", " ") + ":00";
        run(
          () =>
            api(
              event ? "events/" + event.id : "events",
              { ...data, published: !!data.published },
              event ? "PUT" : "POST",
            ),
          "studio",
        );
      }}
    >
      <h1>{event ? "Edit event" : "New event"}</h1>
      <p>
        Leave Publish event unchecked to save a private draft. You can edit it
        from Host an event.
      </p>
      <label>
        Event name
        <input required name="name" defaultValue={event?.name} />
      </label>
      <label>
        Description
        <textarea
          required
          name="description"
          defaultValue={event?.description}
        />
      </label>
      <label>
        Venue or online details
        <input required name="venue" defaultValue={event?.venue} />
      </label>
      <div className="pair">
        <label>
          Capacity
          <input
            name="capacity"
            type="number"
            required
            min="0"
            defaultValue={event?.capacity}
          />
        </label>
        <label>
          Price in paise · INR test mode
          <input
            name="price"
            required
            min="0"
            type="number"
            defaultValue={event?.price ?? 0}
            onChange={(e) => setPrice(Number(e.target.value))}
          />
          <small>
            {price > 0 && price < 100
              ? "Minimum paid price is ₹1 (100 paise)."
              : money(price)}{" "}
            · 100 paise = ₹1
          </small>
        </label>
      </div>
      <label>
        Display timezone
        <input
          required
          name="timezone"
          list="zones"
          defaultValue={
            event?.timezone ?? Intl.DateTimeFormat().resolvedOptions().timeZone
          }
        />
      </label>
      <datalist id="zones">
        {["UTC", ...Intl.supportedValuesOf("timeZone")].map((z) => (
          <option key={z}>{z}</option>
        ))}
      </datalist>
      <p>
        Enter all times in UTC. Paid bookings receive a full test refund for
        cancellations before the deadline.
      </p>
      <div className="pair">
        {(
          [
            ["opens_at", "Registration opens"],
            ["closes_at", "Registration closes"],
            ["starts_at", "Event starts"],
            ["ends_at", "Event ends"],
            ["cancel_at", "Cancel before"],
          ] as const
        ).map(([k, v]) => (
          <label key={k}>
            {v} (UTC)
            <input
              name={k}
              required
              type="datetime-local"
              defaultValue={
                event?.[k].replace(" ", "T").slice(0, 16) ??
                new Date(initial.getTime() + hours[k] * 3600000)
                  .toISOString()
                  .slice(0, 16)
              }
            />
          </label>
        ))}
      </div>
      <label className="inline">
        <input
          name="published"
          type="checkbox"
          defaultChecked={!!event?.published}
        />
        Publish event
      </label>
      <button>Save event</button>
      <a className="link" href="#studio">
        Back to your events
      </a>
    </form>
  );
}
export function Capacity({ e }: { e: EventData }) {
  return (
    <div className="meter">
      <div>
        <i style={{ flex: e.confirmed }} />
        <i style={{ flex: e.held }} />
        <i
          style={{
            flex: e.capacity - e.held - e.confirmed || (!e.capacity ? 1 : 0),
          }}
        />
      </div>
      <small>
        {e.confirmed} confirmed · {e.held} held ·{" "}
        {e.capacity - e.held - e.confirmed} available
      </small>
    </div>
  );
}
export function List({
  events,
  studio = false,
}: {
  events: EventData[];
  studio?: boolean;
}) {
  const [filter, set] = useState("");
  const [visibility, setVisibility] = useState("all");
  const list = events.filter(
    (e) =>
      (visibility === "all" ||
        (visibility === "published") === !!e.published) &&
      (e.name + " " + e.venue).toLowerCase().includes(filter.toLowerCase()),
  );
  return (
    <>
      <div className="heading">
        <h2>{studio ? "Your events" : "Upcoming events"}</h2>
        {studio ? (
          <button onClick={() => go("new")}>Create event</button>
        ) : (
          <label className="search">
            <Search size={18} />
            <input
              type="search"
              placeholder="Search events or venues"
              aria-label="Search events or venues"
              value={filter}
              onChange={(e) => set(e.target.value)}
            />
          </label>
        )}
      </div>
      {studio && events.length > 0 && (
        <div className="mb-6 flex flex-wrap gap-3">
          <input
            className="max-w-sm"
            aria-label="Search your events"
            placeholder="Search your events"
            type="search"
            value={filter}
            onChange={(e) => set(e.target.value)}
          />
          <select
            className="max-w-48"
            aria-label="Event visibility"
            value={visibility}
            onChange={(e) => setVisibility(e.target.value)}
          >
            <option value="all">All events</option>
            <option value="draft">Drafts</option>
            <option value="published">Published</option>
          </select>
        </div>
      )}
      {!list.length && (
        <div className="empty">
          <CalendarDays size={30} />
          <h3>
            {filter || events.length
              ? "No matching events"
              : studio
                ? "Create your first event"
                : "No upcoming events yet"}
          </h3>
          <p>
            {filter || events.length
              ? "Try another search or change the filter."
              : studio
                ? "Start with a draft, then publish when you’re ready."
                : "Events will appear here when organizers publish them."}
          </p>
        </div>
      )}
      <div className="gridlist">
        {list.map((e) => (
          <a
            className="panel card"
            key={e.id}
            href={"#" + (studio ? "report" : "event") + "/" + e.id}
          >
            <div className="heading">
              <strong>
                {when(e.starts_at, e.timezone)} · {e.timezone}
              </strong>
              <ArrowUpRight />
            </div>
            <h3>{e.name}</h3>
            <p className="inline">
              <MapPin size={16} />
              {e.venue}
            </p>
            <Capacity e={e} />
            <b>
              {studio
                ? e.published
                  ? "Published"
                  : "Draft"
                : money(e.price) + (e.price ? " · Test mode" : "")}
            </b>
            {studio && (
              <span className="text-sm font-semibold text-blue-700">
                Manage event · Reports &amp; check-in →
              </span>
            )}
          </a>
        ))}
      </div>
    </>
  );
}
export function Detail({
  e,
  run,
  signed,
}: {
  e: EventData;
  run: Run;
  signed: boolean;
}) {
  const [nonce] = useState(crypto.randomUUID());
  const [wait, set] = useState(false);
  const full = e.capacity <= e.confirmed + e.held;
  const open =
    date(e.opens_at).getTime() <= Date.now() &&
    Date.now() < date(e.closes_at).getTime();
  return (
    <article className="panel form">
      <strong>
        {when(e.starts_at, e.timezone)} – {when(e.ends_at, e.timezone)} ·{" "}
        {e.timezone}
      </strong>
      <h1>{e.name}</h1>
      <b>{e.venue}</b>
      <p className="description">{e.description}</p>
      <Capacity e={e} />
      <h2>
        {money(e.price)} {e.price > 0 && "· Test mode"}
      </h2>
      <p>
        Registration runs from {when(e.opens_at, e.timezone)} to{" "}
        {when(e.closes_at, e.timezone)}. Cancel before{" "}
        {when(e.cancel_at, e.timezone)}{" "}
        {e.price > 0 && "for a full test refund"}.
      </p>
      {open ? (
        <>
          <label className="inline">
            <input
              type="checkbox"
              checked={wait}
              onChange={(t) => set(t.target.checked)}
            />
            Join the waiting list if full
          </label>
          <button
            disabled={signed && full && !wait}
            onClick={() =>
              signed
                ? run(
                    () => api("events/" + e.id + "/book", { wait, nonce }),
                    "bookings",
                  )
                : go("login/" + e.id)
            }
          >
            {!signed
              ? "Sign in to reserve"
              : full
                ? "Join waiting list"
                : "Reserve a place"}
          </button>
        </>
      ) : (
        <p>Registration is closed.</p>
      )}
    </article>
  );
}
