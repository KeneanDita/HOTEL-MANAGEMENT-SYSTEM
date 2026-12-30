import { restore, loginPath, dashboardPath } from "./auth.js";
import { layout } from "./layout.js";
import { authPage, profilePage } from "./pages/auth.js";
import { el, href, link, state } from "./ui.js";
import { home, hotelListing, hotelDetails, roomListing } from "./pages/public.js";
import { customerDashboard, reservationPage, bookingList, bookingDetails } from "./pages/customer.js";
import { managementPage, managementDashboard } from "./pages/admin.js";
import { managerPage } from "./pages/manager.js";
const main = document.querySelector("main");
const parts = location.pathname.split("/").filter(Boolean);
const page = (parts.at(-1) || "index.html").replace(/\.html$/,"");
const role = ["admin","manager","customer"].includes(parts.at(-2)) ? parts.at(-2) : null;
async function start() {
    let account;
    try { account = await restore(); }
    catch (error) {
        if (role) { state(main,error.message, start); return; }
        account = null;
    }
    if (role && !account) { location.replace(href(loginPath())); return; }
    if (role && account.role !== role) { location.replace(href("403.html")); return; }
    if (account && ["login","register"].includes(page)) { location.replace(href(dashboardPath(account))); return; }
    layout(main,account,role);
    if (["login","register"].includes(page)) authPage(main,page);
    else if (page === "profile" && role) profilePage(main);
    else if (role === "manager" && ["dashboard","hotels","rooms","amenities","bookings"].includes(page)) managerPage(main,page,account);
    else if (role === "admin" && ["dashboard","statistics"].includes(page)) managementDashboard(main,account,page==="statistics");
    else if (role === "admin" && ["hotels","rooms","users","amenities","bookings"].includes(page)) managementPage(main,page,account);
    else if (role === "customer" && page === "dashboard") customerDashboard(main,account);
    else if (role === "customer" && page === "reservation") reservationPage(main);
    else if (role === "customer" && page === "bookings") bookingList(main);
    else if (role === "customer" && ["booking-details","confirmation"].includes(page)) bookingDetails(main,page === "confirmation");
    else if (!role && ["index","hotels","hotel-details","rooms"].includes(page)) ({index:home,hotels:hotelListing,"hotel-details":hotelDetails,rooms:roomListing})[page](main);
    else if (page === "403" || page === "404") main.append(el("section",{class:"container section"},el("h1",{},page === "403" ? "Access denied" : "Page not found"),link("Return home","index.html","button")));
    else main.append(el("section",{class:"container section"},el("h1",{},page === "index" ? "Welcome" : page.replaceAll("-"," ")),link("Explore hotels","hotels.html","button")));
}
window.addEventListener("session-expired",()=>{if(role)location.replace(href(loginPath()+"&expired=1"));});
start();





