import { el, link, button, href, notify, title } from "./ui.js";
import { logout, dashboardPath } from "./auth.js";
const menus = {
    admin: ["dashboard","users","hotels","rooms","amenities","bookings","statistics","profile"],
    manager: ["dashboard","hotels","rooms","amenities","bookings","profile"],
    customer: ["dashboard","bookings","profile"]
};
function navLink(label, path) {
    const node = link(label, path);
    if (location.pathname === new URL(node.href).pathname) node.setAttribute("aria-current","page");
    return node;
}
function signOut() {
    return button("Sign out", async () => {
        try { await logout(); } catch (error) { notify(error.message,"error"); }
    }, "text-button");
}
export function layout(main, account, role) {
    const skip = link("Skip to content", "#main-content","skip-link");
    skip.setAttribute("href","#main-content");
    document.body.prepend(skip);
    document.body.append(el("div",{id:"notifications","aria-live":"polite"}));
    if (role && account) {
        const sidebar = el("aside",{class:"sidebar"}, link("Hotel Management","index.html","brand"),
            el("p",{class:"sidebar-caption"},title(role) + " workspace"),
            el("nav",{"aria-label":"Workspace navigation"},menus[role].map(page => navLink(title(page),role+"/"+page+".html")),
                role === "customer" && navLink("Explore hotels","hotels.html")), signOut());
        const header = el("div",{class:"workspace-header"},el("span",{},account.full_name),link("My profile",role+"/profile.html","text-button"));
        const wrapper = el("div",{class:"dashboard"},sidebar);
        main.replaceWith(wrapper);
        main.className = "workspace";
        wrapper.append(el("div",{},header,main));
        return;
    }
    document.body.insertBefore(el("header",{class:"site-header"},link("Hotel Management","index.html","brand"),
        el("nav",{class:"site-nav","aria-label":"Main navigation"},navLink("Home","index.html"),navLink("Explore hotels","hotels.html"),
        navLink("Rooms","rooms.html"), account ? [navLink("My account",dashboardPath(account)),signOut()] : [navLink("Sign in","login.html"),link("Register","register.html","button")])),main);
    main.after(el("footer",{class:"site-footer"},el("div",{},el("strong",{class:"brand"},"Hotel Management"),el("p",{},"Find your next stay.")),
        el("nav",{class:"site-nav","aria-label":"Footer navigation"},link("Explore hotels","hotels.html"),link("Rooms","rooms.html"))));
}
