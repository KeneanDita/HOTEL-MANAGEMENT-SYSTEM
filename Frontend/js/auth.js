import { api, clearToken } from "./api.js";
import { href } from "./ui.js";
let user = null;
export const currentUser = () => user;
export async function restore() {
    try { user = (await api("/auth/me")).user; }
    catch (error) { if (error.status !== 401) throw error; user = null; }
    return user;
}
export async function authenticate(mode, body) {
    user = (await api("/auth/" + mode, {method:"POST", body})).user;
    return user;
}
export async function logout() {
    await api("/auth/logout", {method:"POST"});
    user = null;
    clearToken();
    location.assign(href("index.html"));
}
export function dashboardPath(account = user) { return account.role + "/dashboard.html"; }
export function loginPath() {
    return "login.html?next=" + encodeURIComponent(location.pathname + location.search);
}
export function afterLogin(account) {
    const next = new URLSearchParams(location.search).get("next");
    if (next && account.role === "customer") {
        const url = new URL(next, location.origin);
        if (url.origin === location.origin && url.pathname.startsWith(new URL("customer/", href("index.html")).pathname)) {
            location.assign(url.href);
            return;
        }
    }
    location.assign(href(dashboardPath(account)));
}
