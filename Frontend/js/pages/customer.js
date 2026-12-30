import { bookings } from "../services/bookings.js";
import { dashboard } from "../services/dashboard.js";
import { rooms } from "../services/rooms.js";
import { availability } from "../services/availability.js";
import { dateFields, date } from "./public.js";
import { el, link, href, button, field, form, load, state, money, badge, notify, confirmAction } from "../ui.js";
const params = new URLSearchParams(location.search);
const bookingPath = id => "customer/booking-details.html?id="+id;
const canCancel = booking => ["pending","confirmed"].includes(booking.status) && booking.check_in_date > date();

function heading(main,title,description,action) {
    main.append(el("div",{class:"section-head customer-heading"},el("div",{},el("h1",{},title),el("p",{class:"muted"},description)),action));
}
function pair(label,value) {
    return el("div",{class:"detail-pair"},el("dt",{},label),el("dd",{},value ?? "—"));
}
function summary(data) {
    return el("dl",{class:"stay-summary"},pair("Check-in",data.check_in_date || data.check_in),
        pair("Check-out",data.check_out_date || data.check_out),pair("Guests",data.guests_count ?? data.guests),
        pair("Nights",data.nights),pair("Nightly rate",money(data.price_per_night)),
        el("div",{class:"detail-pair summary-total"},el("dt",{},"Total"),el("dd",{},money(data.total_price))));
}
function bookingCard(booking,refresh) {
    const actions = el("div",{class:"actions"},link("View booking",bookingPath(booking.id),"button outline"));
    if (canCancel(booking)) actions.append(button("Cancel booking",()=>confirmAction("Cancel this reservation? Your selected room will be released.",async()=>{
        await bookings.cancel(booking.id);notify("Reservation cancelled.");await refresh();
    }),"text-button"));
    return el("article",{class:"booking-card panel"},el("div",{class:"section-head"},el("span",{class:"eyebrow"},"Reference #"+booking.id),badge(booking.status)),
        el("h3",{},booking.hotel_name),el("p",{class:"muted"},booking.room_type+" · Room "+booking.room_number),
        el("div",{class:"booking-dates"},el("span",{},booking.check_in_date),el("span",{"aria-hidden":"true"},"→"),el("span",{},booking.check_out_date)),
        el("div",{class:"section-head"},el("strong",{},money(booking.total_price)),el("span",{class:"muted"},booking.nights+" night(s)")),actions);
}
export function customerDashboard(main,account) {
    heading(main,"Welcome, "+account.full_name.split(" ")[0],"Manage upcoming stays and discover your next destination.",link("Explore stays","hotels.html","button"));
    const content=el("div",{});
    main.append(content);
    load(content,async()=>{
        const data=await dashboard();
        const stats=data.stats;
        const metrics=[["Total stays",stats.total_reservations],["Upcoming",stats.upcoming_reservations],["Completed",stats.completed_reservations],["Cancelled",stats.cancelled_reservations]];
        content.replaceChildren(el("div",{class:"grid customer-metrics"},metrics.map(([label,value])=>el("div",{class:"metric"},el("span",{class:"muted"},label),el("strong",{},value)))),
            el("div",{class:"section-head customer-section"},el("h2",{},"Recent bookings"),link("All bookings","customer/bookings.html","inline-link")));
        const recent=el("div",{class:"grid"});
        content.append(recent);
        if (!stats.recent_bookings.length) state(recent,"Your next stay is waiting. Explore hotels to make your first reservation.");
        else recent.append(...stats.recent_bookings.map(item=>bookingCard(item,()=>load(content,async()=>{location.reload();}))));
    });
}
export function reservationPage(main) {
    const roomId=params.get("room_id");
    heading(main,"Reserve your stay","Choose your dates, review your total and submit your reservation.",link("Browse rooms","rooms.html","button outline"));
    const content=el("div",{});
    main.append(content);
    load(content,async()=>{
        const room=await rooms.get(roomId);
        const quote=el("section",{class:"panel reservation-summary"});
        let selected=null;
        const dates=dateFields();
        const guests=dates[2].querySelector("input");
        guests.max=room.max_occupancy;
        if(Number(guests.value)>room.max_occupancy) guests.value=room.max_occupancy;
        const reservation=form([...dates,field("special_requests","Special requests",{type:"textarea",maxlength:2000,placeholder:"Optional requests for the hotel"})],
            "Check availability",async values=>{
                if(values.check_out<=values.check_in)throw new Error("Check-out must be after check-in.");
                selected=null;
                state(quote,"Checking availability…");
                let result;
                try {result=await availability({room_id:roomId,check_in:values.check_in,check_out:values.check_out,guests:values.guests});}
                catch(error){state(quote,error.message);throw error;}
                if(!result.available){state(quote,result.reason || "This room is unavailable for your selected dates.");return;}
                selected={...values,room_id:roomId};
                quote.replaceChildren(el("p",{class:"eyebrow"},"Your reservation"),el("h2",{},room.hotel_name),el("p",{},room.room_type+" · Room "+room.room_number),
                    summary({...result,guests:values.guests}),el("p",{class:"muted"},"Price calculated by the hotel. Your reservation will be pending until confirmed."),
                    button("Submit reservation",async event=>{
                        if(!selected)return;
                        const control=event.currentTarget;control.disabled=true;
                        try {
                            const booking=await bookings.create({room_id:Number(roomId),check_in_date:selected.check_in,check_out_date:selected.check_out,
                                guests_count:Number(selected.guests),special_requests:selected.special_requests});
                            location.assign(href("customer/confirmation.html?id="+booking.id));
                        } catch(error) {
                            notify(error.message,"error");
                            if(error.status===409){selected=null;state(quote,"Availability has changed. Choose new dates and check again.");}
                            else control.disabled=false;
                        }
                    }));
            });
        reservation.addEventListener("input",()=>{if(selected){selected=null;state(quote,"Your reservation details changed. Check availability again.");}});
        content.replaceChildren(el("div",{class:"reservation-layout"},el("section",{class:"panel"},el("p",{class:"eyebrow"},room.hotel_name),el("h2",{},room.room_type),
            el("p",{class:"muted"},room.description || "Room "+room.room_number),el("p",{},room.bed_configuration+" · Up to "+room.max_occupancy+" guests"),reservation),quote));
        state(quote,"Check availability to see your final price.");
        if(params.has("check_in")&&params.has("check_out"))reservation.requestSubmit();
    });
}
export function bookingList(main) {
    heading(main,"My bookings","View your reservations, check their status and manage upcoming stays.",link("Find a stay","hotels.html","button"));
    let status="";
    const results=el("div",{});
    const count=el("p",{class:"muted","aria-live":"polite"});
    async function refresh(page=1){
        await load(results,async()=>{
            const data=await bookings.list({status,page,per_page:9});
            count.textContent=data.pagination.total+" reservations";
            if(!data.items.length){state(results,"No reservations match this filter.");return;}
            results.replaceChildren(el("div",{class:"grid"},data.items.map(item=>bookingCard(item,()=>refresh(page)))));
            if(data.pagination.total_pages>1){
                const previous=button("Previous",()=>refresh(page-1),"text-button");
                const next=button("Next",()=>refresh(page+1),"text-button");
                previous.disabled=page===1;next.disabled=page>=data.pagination.total_pages;
                results.append(el("div",{class:"pagination"},previous,el("span",{},"Page "+page+" of "+data.pagination.total_pages),next));
            }
        });
    }
    const filter=form([field("status","Booking status",{choices:[{value:"",label:"All statuses"},"pending","confirmed","cancelled","completed"]})],"Apply filter",async values=>{status=values.status;await refresh();});
    filter.classList.add("search-panel");
    main.append(filter,count,results);refresh();
}
export function bookingDetails(main,confirmation=false) {
    heading(main,confirmation?"Reservation submitted":"Booking details",confirmation?"Your reservation is recorded. Check its current status below.":"Your stay information and reservation status.",link("My bookings","customer/bookings.html","button outline"));
    const content=el("div",{});
    main.append(content);
    const refresh=()=>load(content,async()=>{
        const booking=await bookings.get(params.get("id"));
        const details=el("section",{class:"panel"},el("div",{class:"section-head"},el("p",{class:"eyebrow"},"Booking #"+booking.id),badge(booking.status)),
            el("h2",{},booking.hotel_name),el("p",{},booking.room_type+" · Room "+booking.room_number),
            el("p",{class:"muted"},[booking.hotel_location,booking.hotel_city,booking.hotel_country].filter(Boolean).join(", ")),
            summary(booking),el("h3",{},"Special requests"),el("p",{},booking.special_requests || "None"));
        if(canCancel(booking))details.append(button("Cancel reservation",()=>confirmAction("Are you sure you want to cancel this booking?",async()=>{
            await bookings.cancel(booking.id);notify("Reservation cancelled.");await refresh();
        }),"button outline"));
        content.replaceChildren(details);
    });
    refresh();
}
