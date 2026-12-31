import fs from "node:fs";
const origin = process.env.RENDER_API_ORIGIN;
if (origin && !/^https:\/\/[a-z0-9-]+\.onrender\.com$/.test(origin))
  throw Error("Use the HTTPS Render service origin without a trailing slash");
const entry = JSON.parse(fs.readFileSync("public/build/manifest.json"))[
  "resources/main.tsx"
];
const dir = ".vercel/output";
fs.mkdirSync(dir + "/static", { recursive: true });
fs.cpSync("public/build/assets", dir + "/static/assets", { recursive: true });
const css = entry.css
  .map((file) => `<link rel="stylesheet" href="/${file}">`)
  .join("");
fs.writeFileSync(
  dir + "/static/index.html",
  `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SlotLedger · Events</title>${css}</head><body><div id="root" ${origin ? "" : "data-offline='true'"}></div><script type="module" src="/${entry.file}"></script></body></html>`,
);
const csp = fs
  .readFileSync("public/.htaccess", "utf8")
  .match(/Content-Security-Policy "([^"]+)"/)[1];
const routes = [
  {
    src: "/(.*)",
    headers: {
      "Content-Security-Policy": csp,
      "X-Content-Type-Options": "nosniff",
      "Referrer-Policy": "same-origin",
    },
    continue: true,
  },
  ...(origin
    ? [
        {
          src: "/api/(.*)",
          dest: origin + "/api/$1",
          headers: { "Cache-Control": "private, no-store" },
        },
      ]
    : []),
  { src: "/", dest: "/index.html" },
];
fs.writeFileSync(dir + "/config.json", JSON.stringify({ version: 3, routes }));
