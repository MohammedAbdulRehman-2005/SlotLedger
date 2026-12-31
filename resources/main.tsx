import { createRoot } from "react-dom/client";
import { useEffect, useState, ComponentProps, ReactNode } from "react";
import { Ticket } from "lucide-react";
import { api, go, Run, Session, EventData } from "./api";
import { List, Editor, Detail } from "./Events";
import { Bookings } from "./Bookings";
import { Hero, Access } from "./Home";
import { Report, Admin } from "./Reports";
import "./style.css";
function App() {
  const [hash, change] = useState(location.hash);
  const [session, setSession] = useState<Session>();
  const [content, set] = useState<ReactNode>();
  const [error, fail] = useState("");
  const [offline, setOffline] = useState(false);
  const [busy, pending] = useState(false);
  const [rev, reload] = useState(0);
  const [page, id] = hash.slice(1).split("/");
  const user = session?.user;
  const refresh = () => reload((n) => n + 1);
  const run: Run = async (fn, target) => {
    if (busy) return;
    pending(true);
    fail("");
    try {
      await fn();
      if (target && target !== page) go(target);
      else refresh();
    } catch (e) {
      fail((e as Error).message);
      window.scrollTo(0, 0);
    } finally {
      pending(false);
    }
  };
  useEffect(() => {
    const navigate = () => {
      change(location.hash);
      window.scrollTo(0, 0);
    };
    window.addEventListener("hashchange", navigate);
    return () => window.removeEventListener("hashchange", navigate);
  }, []);
  useEffect(() => {
    let active = true;
    fail("");
    set(null);
    async function load() {
      const session = await api<Session>("session");
      if (!active) return;
      setSession(session);
      const offset = session.now * 1000 - Date.now();
      if (
        ["studio", "new", "edit", "report"].includes(page) &&
        session.user?.role !== "organizer"
      ) {
        const account = session.user;
        return (
          <section className="panel form">
            <h1>Host an event</h1>
            <p>
              Create free or paid events, set seat limits, manage registrations
              and check in guests.
            </p>
            {!account ? (
              <>
                <a className="button" href="#login/studio">
                  Sign in to host
                </a>
                <a className="link" href="#register/studio">
                  Create an account
                </a>
              </>
            ) : account.suspended ? (
              <p>Access is suspended. Contact your administrator.</p>
            ) : account.role === "admin" ? (
              <>
                <p>
                  Use a separate organizer account to host events. Approve its
                  request in Administration.
                </p>
                <a className="button" href="#admin">
                  Review accounts
                </a>
              </>
            ) : account.organizer_requested_at ? (
              <>
                <strong role="status">Waiting for organizer approval</strong>
                <p>
                  Ask your administrator to approve {account.email} under Admin.
                  Then check your access here.
                </p>
                <button onClick={refresh}>Check access</button>
                {["localhost", "127.0.0.1"].includes(location.hostname) && (
                  <details>
                    <summary className="cursor-pointer">
                      Running SlotLedger on your computer?
                    </summary>
                    <p className="my-3">
                      In the project folder, run this command and confirm only
                      if the email matches your account.
                    </p>
                    <code className="block rounded-lg bg-slate-100 p-3 select-all">
                      docker compose exec app php artisan ledger:organizer{" "}
                      {account.id}
                    </code>
                  </details>
                )}
              </>
            ) : (
              <>
                <p>
                  Request organizer access for <b>{account.email}</b>. You can
                  keep booking events while you wait for approval.
                </p>
                <button onClick={() => run(() => api("organizer-request", {}))}>
                  Request organizer access
                </button>
              </>
            )}
          </section>
        );
      }
      switch (page) {
        case "login":
        case "register":
          return <Access register={page === "register"} id={id} run={run} />;
        case "event":
          return (
            <Detail
              e={await api<EventData>("events/" + id)}
              run={run}
              signed={!!session.user}
            />
          );
        case "bookings":
        case "ticket":
          return (
            <Bookings
              items={await api<ComponentProps<typeof Bookings>["items"]>(
                "bookings",
              )}
              id={id}
              offset={offset}
              run={run}
            />
          );
        case "studio":
          return <List events={await api<EventData[]>("manage")} studio />;
        case "new":
        case "edit":
          return (
            <Editor
              event={id ? await api<EventData>("events/" + id) : undefined}
              run={run}
            />
          );
        case "report":
          return (
            <Report
              data={await api<ComponentProps<typeof Report>["data"]>(
                "events/" + id + "/report",
              )}
              run={run}
            />
          );
        case "admin":
          return (
            <Admin
              data={await api<ComponentProps<typeof Admin>["data"]>("admin")}
              run={run}
            />
          );
        default:
          return (
            <>
              <Hero />
              <List events={await api<EventData[]>("events")} />
            </>
          );
      }
    }
    load()
      .then((view) => {
        if (active) set(view);
      })
      .catch((e) => {
        if (active) {
          if (e.message === "Registration is currently offline.") {
            setOffline(true);
          } else fail(e.message);
        }
      });
    return () => {
      active = false;
    };
  }, [hash, rev]);
  if (offline) return <Preview />;
  return (
    <>
      <header>
        <nav>
          <a className="brand" href="#home">
            <Ticket />
            SlotLedger
          </a>
          <a
            href="#home"
            aria-current={!page || page === "home" ? "page" : undefined}
          >
            Events
          </a>
          {user ? (
            <>
              <a href="#bookings">My registrations</a>
              <a
                href="#studio"
                aria-current={page === "studio" ? "page" : undefined}
              >
                {user.role === "organizer" ? "Organizer" : "Host an event"}
              </a>
              {user.role === "admin" && <a href="#admin">Admin</a>}
              <button
                className="secondary"
                onClick={() => run(() => api("logout", {}), "home")}
              >
                Sign out
              </button>
            </>
          ) : (
            <>
              <a href="#studio">Host an event</a>
              <a href="#login">Sign in</a>
              <a className="button" href="#register">
                Get started
              </a>
            </>
          )}
        </nav>
      </header>
      <main>
        {session?.test && (
          <div className="notice">Isolated test database · Test data only</div>
        )}
        {error && (
          <div role="alert" className="notice">
            {error} <button onClick={refresh}>Retry</button>
          </div>
        )}
        {((!content && !error) || busy) && <p role="status">Loading…</p>}
        <fieldset disabled={busy} className="min-w-0">
          {content}
        </fieldset>
      </main>
    </>
  );
}
function Preview() {
  return (
    <>
      <header>
        <nav>
          <a className="brand" href="/">
            <Ticket />
            SlotLedger
          </a>
          <span>Event registration</span>
        </nav>
      </header>
      <main className="stack">
        <Hero />
        <section className="panel stack">
          <h2>Registration is currently offline</h2>
          <p>
            Event listings, organizer access and bookings will be available when
            the booking service is connected.
          </p>
          <div><button onClick={() => location.reload()}>Check again</button></div>
        </section>
      </main>
    </>
  );
}
const root = document.getElementById("root")!;
createRoot(root).render(root.dataset.offline ? <Preview /> : <App />);
