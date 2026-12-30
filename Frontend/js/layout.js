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
        const sidebar = el("aside",{class:"sidebar"}, link("Luma.","index.html","brand"),
            el("p",{class:"sidebar-caption"},title(role) + " workspace"),
            el("nav",{"aria-label":"Workspace navigation"},menus[role].map(page => navLink(title(page),role+"/"+page+".html")),
                role === "customer" && navLink("Stays","hotels.html")), signOut());
        const header = el("div",{class:"workspace-header"},el("span",{},account.full_name),link("My profile",role+"/profile.html","text-button"));
        const wrapper = el("div",{class:"dashboard"},sidebar);
        main.replaceWith(wrapper);
        main.className = "workspace";
        wrapper.append(el("div",{},header,main));
        return;
    }
    const navigation = el("nav",{class:"site-nav","aria-label":"Main navigation",id:"site-navigation"},navLink("Home","index.html"),navLink("Stays","hotels.html"),navLink("Rooms","rooms.html"),account ? [navLink("My account",dashboardPath(account)),signOut()] : [navLink("Sign in","login.html"),link("Join Luma","register.html","button")]);
    const toggle=button("Menu",()=>{const open=toggle.getAttribute("aria-expanded")!=="true";toggle.setAttribute("aria-expanded",String(open));navigation.classList.toggle("is-open",open);},"mobile-menu text-button");
    toggle.setAttribute("aria-controls","site-navigation");toggle.setAttribute("aria-expanded","false");
    document.body.insertBefore(el("header",{class:"site-header"},link("Luma.","index.html","brand"),toggle,navigation),main);
    const footer=el("footer",{class:"site-footer"},
        el("section",{class:"footer-upper"},el("div",{class:"container footer-upper-inner"},
            el("div",{},el("p",{class:"eyebrow"},"Your next journey"),el("h2",{},"Somewhere wonderful awaits.")),
            link("Discover your stay ↗","hotels.html","button secondary"))),
        el("div",{class:"container footer-main"},
            el("div",{class:"footer-brand"},
                link("Luma.","index.html","brand"),
                el("p",{},"Thoughtful stays. Memorable journeys. Discover your next home away from home.")),
            el("nav",{class:"footer-links","aria-label":"Explore Luma"},el("h3",{},"Explore"),
                link("Home","index.html"),link("Find a hotel","hotels.html"),link("Browse rooms","rooms.html")),
            el("nav",{class:"footer-links","aria-label":"Account"},el("h3",{},"Your account"),
                account ? [link("My account",dashboardPath(account)),account.role==="customer"&&link("My bookings","customer/bookings.html")] :
                [link("Sign in","login.html"),link("Create an account","register.html")])),
        el("div",{class:"container footer-bottom"},el("span",{},"© "+new Date().getFullYear()+" Luma"),el("a",{href:"#main-content",class:"footer-top-link"},"Back to top ↑")));
    main.after(footer);
}
