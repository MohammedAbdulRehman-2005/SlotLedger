import { Run, api, User, EventData, money } from "./api";
import { Capacity } from "./Events";
type Row = Record<string, string | number | null>;
type ReportData = {
  event: EventData;
  summary: Record<string, number>;
  trends: { confirmed_at: Row[]; checked_at: Row[] };
  people: Row[];
};
type AdminData = {
  users: User[];
  events: number;
  confirmed: number;
  failed_jobs: number;
  audits: Row[];
  payments: Row[];
  refunds: Row[];
  webhooks: Row[];
};
function Table({ rows }: { rows: Row[] }) {
  if (!rows.length) return <p>No records yet.</p>;
  return (
    <div className="table">
      <table>
        <thead>
          <tr>
            {Object.keys(rows[0]).map((k) => (
              <th key={k}>{k.replaceAll("_", " ")}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, i) => (
            <tr key={i}>
              {Object.entries(row).map(([k, v]) => (
                <td key={k}>{v ?? "—"}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
export function Report({ data, run }: { data: ReportData; run: Run }) {
  const { event: e, summary, people, trends } = data;
  return (
    <div className="stack">
      <a className="link" href="#studio">
        ← Your events
      </a>
      <div className="heading">
        <h1>{e.name}</h1>
        <a className="button" href={"#edit/" + e.id}>
          Edit event
        </a>
      </div>
      <section className="panel stack">
        <h2>
          {e.capacity} seats · {e.published ? "Published" : "Draft"}
        </h2>
        <Capacity e={e} />
        {e.published ? (
          <a className="link" href={"#event/" + e.id}>
            View public event
          </a>
        ) : (
          <p>Open Edit event and select Publish event to list this draft.</p>
        )}
        <h3>Operations · Test payments</h3>
        <div className="stats">
          {Object.entries(summary).map(([k, v]) => (
            <div key={k}>
              {k}
              <b>
                {["captured", "refunded"].includes(k)
                  ? Number(v)
                    ? money(Number(v))
                    : "₹0.00"
                  : v}
              </b>
            </div>
          ))}
        </div>
      </section>
      <form
        className="panel stack"
        onSubmit={(t) => {
          t.preventDefault();
          const token = new FormData(t.currentTarget).get("token");
          run(async () => {
            const result = await api<{ checked: number }>(
              "events/" + e.id + "/checkin",
              { token },
            );
            alert("Checked in ticket #" + result.checked);
          });
        }}
      >
        <label>
          Ticket token
          <input
            required
            name="token"
            autoComplete="off"
            placeholder="Scan with a QR reader or paste the token"
          />
        </label>
        <button>Check in</button>
      </form>
      <div className="panel stack">
        <h2>Participants</h2>
        <a href={"/api/events/" + e.id + "/export"} className="link">
          Export CSV
        </a>
        <small>Times in UTC · Amounts in test paise</small>
        <Table rows={people} />
      </div>
      <div className="pair">
        <section className="panel">
          <h3>Confirmations by day · UTC</h3>
          <Table rows={trends.confirmed_at} />
        </section>
        <section className="panel">
          <h3>Attendance by day · UTC</h3>
          <Table rows={trends.checked_at} />
        </section>
      </div>
    </div>
  );
}
export function Admin({ data, run }: { data: AdminData; run: Run }) {
  const requests = data.users.filter(
    (u) => u.role === "attendee" && u.organizer_requested_at && !u.suspended,
  );
  return (
    <div className="stack">
      <h1>Administration</h1>
      <p>
        {data.events} events · {data.confirmed} confirmed · {data.failed_jobs}{" "}
        failed jobs
      </p>
      <section className="panel stack">
        <h2>Organizer requests ({requests.length})</h2>
        {!requests.length && <p>No pending requests.</p>}
        {requests.map((u) => (
          <div key={u.id} className="flex flex-wrap items-center gap-3">
            <span className="mr-auto">
              {u.name} · {u.email}
            </span>
            <button
              onClick={() =>
                run(() => api("users/" + u.id, { role: "organizer" }, "PATCH"))
              }
            >
              Approve
            </button>
            <button
              className="secondary"
              onClick={() =>
                run(() => api("users/" + u.id, { role: "attendee" }, "PATCH"))
              }
            >
              Decline
            </button>
          </div>
        ))}
      </section>
      <section className="panel table">
        <table>
          <thead>
            <tr>
              <th>Account</th>
              <th>Role</th>
              <th>Access</th>
            </tr>
          </thead>
          <tbody>
            {data.users.map((u) => {
              const update = (fields: object) =>
                run(() => api("users/" + u.id, fields, "PATCH"));
              return (
                <tr key={u.id}>
                  <td>
                    {u.name}
                    <br />
                    {u.email}
                  </td>
                  <td>
                    {u.role === "admin" ? (
                      "admin"
                    ) : (
                      <select
                        aria-label={"Role for " + u.email}
                        value={u.role}
                        onChange={(t) => update({ role: t.target.value })}
                      >
                        <option>organizer</option>
                        <option>attendee</option>
                      </select>
                    )}
                  </td>
                  <td>
                    {u.role !== "admin" && (
                      <button
                        onClick={() => update({ suspended: !u.suspended })}
                      >
                        {u.suspended ? "Restore" : "Suspend"}
                      </button>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </section>
      <h2>Test mode · Review and audit</h2>
      {(["payments", "refunds", "webhooks", "audits"] as const).map((k) => (
        <section key={k} className="panel">
          <h3>{k}</h3>
          <Table rows={data[k]} />
        </section>
      ))}
    </div>
  );
}
