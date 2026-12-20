import Echo from "laravel-echo";
import Pusher from "pusher-js";

window.Pusher = Pusher;

const scheme =
    import.meta.env.VITE_REVERB_SCHEME ||
    window.location.protocol.replace(":", "");

const host = import.meta.env.VITE_REVERB_HOST || window.location.hostname;

const port = Number(
    import.meta.env.VITE_REVERB_PORT ||
        window.location.port ||
        (scheme === "https" ? 443 : 80),
);

window.Echo = new Echo({
    broadcaster: "reverb",
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: host,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === "https",
    enabledTransports: ["ws", "wss"],
});
