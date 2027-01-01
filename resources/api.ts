export type User = {
  id: number;
  name: string;
  email: string;
  role: "attendee" | "organizer" | "admin";
  suspended: boolean;
  organizer_requested_at: string | null;
};
export type EventData = {
  id: number;
  name: string;
  venue: string;
  description: string;
  capacity: number;
  held: number;
  confirmed: number;
  price: number;
  published: number;
  starts_at: string;
  ends_at: string;
  opens_at: string;
  closes_at: string;
  cancel_at: string;
  timezone: string;
};
export type Session = {
  user: User | null;
  csrf: string;
  now: number;
  test: boolean;
};
let token = "";
export async function api<T = unknown>(
  path: string,
  body?: unknown,
  method = body ? "POST" : "GET",
): Promise<T> {
  const send = () =>
    fetch("/api/" + path, {
      method,
      body: body ? JSON.stringify(body) : undefined,
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-CSRF-TOKEN": token,
      },
    });
  let res = await send();
  // A sleeping service can return a gateway error during startup.
  // A write may already have committed even when its response was lost.
  if (method === "GET" && [502, 503, 504].includes(res.status)) {
    await new Promise((resolve) => setTimeout(resolve, 1500));
    res = await send();
  }
  const data = res.status === 204 ? null : await res.json().catch(() => null);
  if (!res.ok)
    throw Error(data?.message || "Request failed (" + res.status + ")");
  if (data?.csrf) token = data.csrf;
  return data;
}
export const date = (s: string) => new Date(s.replace(" ", "T") + "Z");
export const when = (s: string, timeZone: string) =>
  date(s).toLocaleString("en-IN", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone,
  });
export const money = (p: number) =>
  p
    ? "₹" +
      Math.floor(p / 100).toLocaleString("en-IN") +
      "." +
      String(p % 100).padStart(2, "0")
    : "Free";
export const go = (page: string) => {
  location.hash = page;
};
export type Run = (fn: () => Promise<unknown>, page?: string) => void;
