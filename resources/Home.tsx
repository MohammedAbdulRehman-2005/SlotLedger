import { api, Run } from "./api";
export function Hero() {
  return (
    <div className="hero">
      <section>
        <h1>
          Find your event.
          <br />
          <em>Save your seat.</em>
        </h1>
        <p>
          Explore workshops and community events, reserve a place and keep your
          tickets together.
        </p>
      </section>
      <svg viewBox="0 0 480 340" aria-hidden="true">
        <circle cx="257" cy="176" r="147" fill="#224580" />
        <g stroke="#4971aa" fill="none">
          {[109, 127, 165, 184, 204].map((r) => (
            <circle key={r} cx="257" cy="176" r={r} />
          ))}
        </g>
        <g transform="rotate(12 233 170)">
          <rect x="96" y="98" width="302" height="169" rx="18" fill="#0c1d40" />
          <rect x="98" y="86" width="302" height="169" rx="18" fill="#f4ac4c" />
        </g>
        <g transform="rotate(-13 230 165)">
          <path
            d="M98 76H370Q388 76 388 94V143a17 17 0 0 0 0 34V226Q388 244 370 244H98Q80 244 80 226V177a17 17 0 0 0 0-34V94Q80 76 98 76Z"
            fill="#f3f7ff"
          />
          <path
            d="M304 77V244"
            stroke="#7486aa"
            strokeDasharray="6 6"
            strokeWidth="2"
          />
          <g stroke="#142e56">
            {Array.from({ length: 24 }, (_, i) => (
              <path
                key={i}
                d={"M326 " + (105 + i * 4.8) + "h36"}
                strokeWidth={[1, 3, 2, 1, 4][i % 5]}
              />
            ))}
          </g>
          <rect
            x="113"
            y="106"
            width="86"
            height="103"
            rx="10"
            fill="#3055e9"
          />
          <path
            d="M156 112L164 138L190 126L176 151L197 160L174 168L187 192L164 181L156 205L148 181L125 192L138 168L115 160L136 151L122 126L148 138Z"
            fill="#b8dffe"
          />
          <path
            d="M217 126H280M217 145H268"
            stroke="#17305c"
            strokeWidth="10"
          />
          <path d="M217 182H276M217 195H252" stroke="#899bc0" strokeWidth="5" />
        </g>
        <path
          d="M90 36Q90 65 119 65Q90 65 90 94Q90 65 61 65Q90 65 90 36M404 218Q404 256 442 256Q404 256 404 294Q404 256 366 256Q404 256 404 218"
          fill="#f9ce70"
        />
      </svg>
    </div>
  );
}
export function Access({
  register,
  run,
  id,
}: {
  register: boolean;
  run: Run;
  id: string;
}) {
  return (
    <form
      className="panel form auth"
      onSubmit={(e) => {
        e.preventDefault();
        const fields = Object.fromEntries(new FormData(e.currentTarget));
        run(
          () => api(register ? "register" : "login", fields),
          id === "studio" ? "studio" : id ? "event/" + id : "home",
        );
      }}
    >
      <h1>{register ? "Create account" : "Sign in"}</h1>
      {register && (
        <label>
          Name
          <input required name="name" autoComplete="name" />
        </label>
      )}
      <label>
        Email
        <input name="email" type="email" required autoComplete="email" />
      </label>
      <label>
        Password
        <input
          name="password"
          type="password"
          required
          minLength={12}
          maxLength={72}
          autoComplete={register ? "new-password" : "current-password"}
        />
      </label>
      {register && <small>Use at least 12 characters.</small>}
      <button>{register ? "Create account" : "Sign in"}</button>
      <a
        className="link"
        href={"#" + (register ? "login" : "register") + (id ? "/" + id : "")}
      >
        {register ? "Already registered? Sign in" : "Create an account"}
      </a>
    </form>
  );
}
