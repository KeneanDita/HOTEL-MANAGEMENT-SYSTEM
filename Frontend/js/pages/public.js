import { hotels } from "../services/hotels.js";
import { rooms } from "../services/rooms.js";
import { el, href, link, button, field, form, load, state, money, badge } from "../ui.js";
const photo = name => href("assets/images/" + name);
const images = [
    "Best Hotel Stay Experience in Pune _ Grand Palace Hotel.jpg",
    "Luxury Stay of the Week.jpg", "download (1).jpg", "download (2).jpg"
];
const params = new URLSearchParams(location.search);
const query = values => new URLSearchParams(values).toString();
const hotelPath = id => { const search = new URLSearchParams({id}); for (const key of ["check_in","check_out","guests"]) if (params.has(key)) search.set(key,params.get(key)); return "hotel-details.html?" + search; };
const date = (offset = 0) => {
    const day = new Date();
    day.setDate(day.getDate() + offset);
    return [day.getFullYear(), String(day.getMonth()+1).padStart(2,"0"),String(day.getDate()).padStart(2,"0")].join("-");
};
function photoFor(hotel) {
    if (hotel.image_url) {
        try {
            const url = new URL(hotel.image_url,location.origin);
            if (["http:","https:"].includes(url.protocol)) return url.href;
        } catch {}
    }
    return null;
}
function hotelCard(hotel) {
    const image = photoFor(hotel);
    const illustrative = !image;
    const preview = photo(["download (1).jpg","download (5).jpg","download (3).jpg"][hotel.id % 3]);
    return el("article",{class:"hotel-card"},
        linkImage(image || preview,hotelPath(hotel.id),illustrative ? "Illustrative hotel exterior" : hotel.name),
        illustrative && el("span",{class:"photo-caption"},"Illustrative photo"),
        el("div",{class:"hotel-info"},
            el("div",{class:"hotel-meta"},el("span",{},hotel.city + ", " + hotel.country),
                el("span",{"aria-label":hotel.star_rating+" stars"},"★ "+hotel.star_rating)),
            el("h3",{},link(hotel.name,hotelPath(hotel.id))),
            el("p",{class:"muted"},hotel.description || hotel.location),
            el("div",{class:"hotel-price"},el("span",{},hotel.min_price != null ? "From " + money(hotel.min_price) + " / night" : "View rooms"),
                link("Explore stay →",hotelPath(hotel.id),"inline-link"))));
}
function linkImage(image,path,name) {
    return el("a",{href:href(path),class:"hotel-image","aria-label":"View "+name},
        image ? el("img",{src:image,alt:name,loading:"lazy",onerror:event => event.currentTarget.replaceWith(el("div",{class:"image-placeholder"},"Hotel photo unavailable"))}) :
        el("div",{class:"image-placeholder"},el("span",{},"Hotel photo unavailable")));
}
function renderHotels(container,data) {
    if (!data.items.length) { state(container,"No hotels match your search."); return; }
    container.replaceChildren(el("div",{class:"hotel-grid"},data.items.map(hotelCard)));
}
function renderFeaturedHotels(container,data) {
    if(!data.items.length){state(container,"No hotels are currently available.");return;}
    const slides=data.items.map(hotel=>el("div",{class:"featured-slide"},hotelCard(hotel)));
    const viewport=el("div",{class:"featured-viewport",tabindex:"0","aria-label":"Available hotels"},slides);
    const position=el("span",{class:"featured-position","aria-live":"polite"});
    let index=0, timer, visible=false;
    const previous=button("←",()=>move(index-1,true),"featured-control");
    previous.setAttribute("aria-label","Previous hotel");
    const next=button("→",()=>move(index+1,true),"featured-control");
    next.setAttribute("aria-label","Next hotel");
    function updatePosition(){
        position.textContent=String(index+1).padStart(2,"0")+" / "+String(slides.length).padStart(2,"0");
        previous.disabled=slides.length<2;
        next.disabled=slides.length<2;
    }
    function move(target,manual=false){
        index=(target+slides.length)%slides.length;
        viewport.scrollTo({left:slides[index].offsetLeft,behavior:matchMedia("(prefers-reduced-motion: reduce)").matches?"instant":"smooth"});
        if(manual)updateTimer();
        updatePosition();
    }
    function updateTimer(){
        clearInterval(timer);

        if(visible&&slides.length>1&&!document.hidden&&!matchMedia("(prefers-reduced-motion: reduce)").matches&&!carousel.matches(":hover,:focus-within"))timer=setInterval(()=>move(index+1),8500);
    }
    const controls=el("div",{class:"featured-controls"},position,el("div",{class:"featured-buttons"},previous,next));
    const carousel=el("div",{class:"featured-carousel","aria-roledescription":"carousel","aria-label":"Discover available hotels"},viewport,controls);
    container.replaceChildren(carousel);
    let scrollTimeout;
    viewport.addEventListener("scroll",()=>{
        clearTimeout(scrollTimeout);
        scrollTimeout=setTimeout(()=>{
            index=slides.reduce((closest,slide,i)=>Math.abs(slide.offsetLeft-viewport.scrollLeft)<Math.abs(slides[closest].offsetLeft-viewport.scrollLeft)?i:closest,0);
            updatePosition();
        },150);
    });
    carousel.addEventListener("focusin",updateTimer);
    carousel.addEventListener("focusout",()=>setTimeout(updateTimer,0));
    carousel.addEventListener("mouseenter",()=>clearInterval(timer));
    carousel.addEventListener("mouseleave",updateTimer);
    viewport.addEventListener("wheel",updateTimer,{passive:true});
    viewport.addEventListener("touchstart",updateTimer,{passive:true});
    document.addEventListener("visibilitychange",updateTimer);
    const observer=new IntersectionObserver(entries=>{
        visible=entries[0].isIntersecting;
        if(visible)updateTimer();
        else clearInterval(timer);
    },{threshold:.25});
    observer.observe(carousel);
    updatePosition();
}
function locationSearch() {
    const search = form([field("q","Destination or hotel",{placeholder:"Where would you like to stay?",value:params.get("q") || ""})],
        "Find hotels",async values => { location.assign(href("hotels.html?" + query(values))); });
    search.classList.add("hero-search");
    return search;
}
function carousel() {
    const slides = [
        {image:images[0], alt:"A spacious suite with warm lighting", heading:"Find your next favourite stay.", text:"Explore welcoming hotels across Ethiopia, compare rooms and reserve your stay in a few simple steps."},
        {image:"download (4).jpg", alt:"A warmly lit hotel reception", heading:"Arrive. Unwind. Belong.", text:"Thoughtful hospitality and memorable experiences await."},
        {image:"download (6).jpg", alt:"A bright, comfortable guest room", heading:"Make room for moments.", text:"Find your own little escape, wherever your journey takes you."},
        {image:images[1], alt:"A hotel entrance at dusk", heading:"Your next escape awaits.", text:"Explore our collection of hotels and find your perfect stay."}
    ];
    let index = 0;
    let timer;

    const image = el("img",{src:photo(slides[0].image),alt:slides[0].alt,fetchpriority:"high",class:"carousel-photo"});
    const heading = el("h1",{});
    const description = el("p",{class:"hero-description"},slides[0].text);
    const dots = el("div",{class:"carousel-dots","aria-label":"Select slide"});
    const region = el("section",{class:"travel-hero","aria-roledescription":"carousel","aria-label":"Discover Luma"},
        image,el("div",{class:"hero-shade"}),el("span",{class:"hero-location"},"Ethiopia"),
        el("div",{class:"travel-hero-content"},el("p",{class:"eyebrow"},"Stay somewhere special"),heading,description,
            link("Explore hotels →","hotels.html","button hero-cta")));
    const counter = el("span",{class:"carousel-counter"});
    const previous = button("←",()=>show(index-1,true),"carousel-control");
    previous.setAttribute("aria-label","Previous slide");
    const next = button("→",()=>show(index+1,true),"carousel-control");
    next.setAttribute("aria-label","Next slide");
    slides.forEach((slide,i)=>{
        const dot=button("",()=>show(i,true),"carousel-dot");
        dot.setAttribute("aria-label","Show slide "+(i+1));
        dots.append(dot);
    });
    region.append(el("div",{class:"carousel-tools"},counter,dots,el("div",{class:"carousel-arrows"},previous,next)));
    function show(position,manual=false) {
        index=(position+slides.length)%slides.length;
        const slide=slides[index];
        image.src=photo(slide.image); image.alt=slide.alt;
        if(!matchMedia("(prefers-reduced-motion: reduce)").matches)image.animate([{opacity:.65},{opacity:1}],{duration:280,easing:"ease-out"});
        const words=slide.heading.split(" "); const split=Math.ceil(words.length/2); heading.replaceChildren(document.createTextNode(words.slice(0,split).join(" ")+" "),el("em",{},words.slice(split).join(" "))); description.textContent=slide.text;
        counter.textContent=String(index+1).padStart(2,"0")+" / "+String(slides.length).padStart(2,"0");
        [...dots.children].forEach((dot,i)=>dot.setAttribute("aria-pressed",String(i===index)));
        if(manual)updateTimer();
    }
    function updateTimer() {
        clearInterval(timer);

        if(!document.hidden&&!matchMedia("(prefers-reduced-motion: reduce)").matches&&!region.matches(":hover,:focus-within"))timer=setInterval(()=>show(index+1),3000);
    }
    region.addEventListener("focusin",updateTimer);
    region.addEventListener("focusout",()=>setTimeout(updateTimer,0));
    region.addEventListener("mouseenter",()=>clearInterval(timer));
    region.addEventListener("mouseleave",updateTimer);
    document.addEventListener("visibilitychange",updateTimer);
    show(0);updateTimer();
    return region;
}
export function home(main) {
    const featured = el("div",{class:"home-featured"});
    const dates = dateFields();
    const finder = form([field("q","Destination",{placeholder:"Where to?"}),...dates],"Search stays",async values=>{
        if(values.check_out<=values.check_in)throw new Error("Check-out must be after check-in.");
        location.assign(href("hotels.html?"+query(values)));
    });
    finder.classList.add("travel-search");
    const destinations = [
        ["city.jpg","City break","City stays","Coffee, culture and capital-city stays.","hotels.html?city=Addis+Ababa","Illustrative nighttime city skyline"],
        ["destination-hawassa.jpg","Lakeside escape","Relax & recharge","Slow mornings by the water.","hotels.html?city=Hawassa","Sunset over Lake Hawassa"],
        ["download (6).jpg","Room escapes","Comfortable rooms","Find a room that feels like home.","rooms.html","Comfortable guest room"]
    ];
    const inspiration = el("section",{class:"container section destinations-section",id:"destinations"},
        el("div",{class:"section-head"},el("div",{},el("p",{class:"eyebrow"},"The Luma edit"),el("h2",{},"Where to next?"),
            el("p",{class:"muted"},"Find a stay for every kind of journey.")),link("View all destinations →","hotels.html","button outline")),
        el("div",{class:"destination-grid"},destinations.map(([image,type,label,description,path,alt])=>
            el("a",{class:"destination-card",href:href(path)},
                el("div",{class:"destination-photo"},el("img",{src:photo(image),alt,loading:"lazy"}),
                    el("span",{class:"destination-tag"},type)),
                el("div",{class:"destination-info"},el("div",{},el("h3",{},label),el("p",{},description)),
                    el("span",{class:"destination-arrow","aria-hidden":"true"},"→"))))));
    const advantages = el("section",{class:"container booking-benefits","aria-label":"Booking with Luma"},
        [["⌖","Find a stay that fits","From city hotels to quiet lakeside retreats."],
         ["▰","Compare rooms at a glance","See room types and amenities side by side."],
         ["▤","Keep your trip in one place","View your reservation whenever you need it."]].map(([icon,label,description])=>
            el("div",{class:"booking-benefit"},el("span",{class:"benefit-icon","aria-hidden":"true"},icon),
                el("div",{},el("strong",{},label),el("p",{},description)))));
    document.body.classList.add("is-home");
    const stage=el("div",{class:"container home-stage"},carousel());
    const bookingSearch=el("div",{class:"container search-overlap"},finder);
    main.append(stage,bookingSearch);
    main.append(inspiration,
        el("section",{class:"hotel-feature-band"},el("div",{class:"container section"},
            el("div",{class:"section-head"},el("div",{},el("h2",{},"Discover available hotels"),el("p",{class:"muted"},"Find your perfect room and make yourself at home.")),
                link("View all stays →","hotels.html","button outline")),featured)),
        advantages);
    load(featured,async () => renderFeaturedHotels(featured,await hotels.list({per_page:10,status:"active"})));
}
function pagination(container,data,refresh) {
    const info = data.pagination;
    if (!info || info.total_pages <= 1) return;
    container.append(el("div",{class:"pagination"},button("Previous",()=>refresh(info.page-1),"text-button"),
        el("span",{},"Page "+info.page+" of "+info.total_pages),button("Next",()=>refresh(info.page+1),"text-button")));
    const buttons = container.querySelector(".pagination").querySelectorAll("button");
    buttons[0].disabled = info.page <= 1;
    buttons[1].disabled = info.page >= info.total_pages;
}
export function hotelListing(main) {
    const results = el("div",{});
    const count = el("p",{class:"muted","aria-live":"polite"});
    let filters = {q:params.get("q") || "",city:params.get("city") || "",sort:"name_asc",status:"active"};
    let controller;
    async function refresh(page=1) {
        controller?.abort();
        const request = new AbortController();
        controller = request;
        state(results,"Finding hotels…");
        try {
            const data = await hotels.list({...filters,page,per_page:9},request.signal);
            if (request.signal.aborted) return;
            count.textContent = data.pagination.total+" hotels found";
            renderHotels(results,data);
            pagination(results,data,refresh);
        } catch(error) { if(error.name !== "AbortError") state(results,error.message,()=>refresh(page)); }
    }
    const filter = form([field("q","Search hotels",{value:filters.q,placeholder:"Hotel or destination"}),
        field("city","City",{placeholder:"Any city",value:filters.city}),
        field("min_rating","Minimum stars",{choices:[{value:"",label:"Any rating"},"3","4","5"]}),
        field("sort","Sort by",{choices:[{value:"name_asc",label:"Name A–Z"},{value:"rating_desc",label:"Highest rating"},{value:"newest",label:"Newest"}]})],
        "Search",async data => {filters={...data,status:"active"};await refresh();});
    filter.classList.add("search-panel");
    main.append(el("section",{class:"listing-intro"},el("div",{class:"container"},el("p",{class:"eyebrow"},"Find your destination"),el("h1",{},"Find a hotel"),el("p",{},"Explore hotels and choose a stay that suits you."))),
        el("section",{class:"container section"},filter,count,results));
    refresh();
}
function roomCard(room, dates) {
    const bookPath = "customer/reservation.html?" + query({room_id:room.id,...dates});
    return el("article",{class:"room-card panel"},el("div",{class:"room-icon","aria-hidden":"true"},"▰"),
        el("div",{class:"room-description"},el("p",{class:"eyebrow"},room.hotel_name || "Room "+room.room_number),
            el("h3",{},room.room_type),el("p",{class:"muted"},room.description || ""),
            el("p",{},room.bed_configuration+" · Up to "+room.max_occupancy+" guests"),badge(room.status)),
        el("div",{class:"room-rate"},el("strong",{},money(room.price_per_night)),el("span",{class:"muted"}," per night"),
            room.total_price != null && el("p",{},money(room.total_price)+" total · "+room.nights+" nights"),
            room.status === "available" && link(dates ? "Reserve room" : "Check availability",bookPath,"button")));
}
function roomResults(container,items) {
    container.replaceChildren(...items);
    if (!items.length) state(container,"No rooms match your selection. Try different dates or filters.");
}
function dateFields() {
    const checkIn = field("check_in","Check-in",{type:"date",required:true,min:date(),value:params.get("check_in") || date()});
    const checkOut = field("check_out","Check-out",{type:"date",required:true,min:date(1),value:params.get("check_out") || date(1)});
    const start = checkIn.querySelector("input"), end = checkOut.querySelector("input");
    start.addEventListener("change",()=>{
        const next = new Date(start.value+"T12:00:00Z");
        if (!Number.isNaN(next.getTime())) {
            next.setUTCDate(next.getUTCDate()+1);
            end.min=next.toISOString().slice(0,10);
            if(end.value<end.min)end.value=end.min;
        }
    });
    return [checkIn,checkOut,field("guests","Guests",{type:"number",min:1,max:50,required:true,value:params.get("guests") || 2})];
}
export {dateFields, date};
export function hotelDetails(main) {
    const id=params.get("id"), content=el("div",{class:"container section"});
    main.append(content);
    load(content,async ()=>{
        const hotel=await hotels.get(id);
        const result = el("div",{class:"room-list"});
        const availabilityForm=form(dateFields(),"Find available rooms",async dates=>{
            if(dates.check_out<=dates.check_in)throw new Error("Check-out must be after check-in.");
            await load(result,async()=>{
                const data=await hotels.available(id,dates);
                roomResults(result,data.rooms.map(room=>roomCard(room,dates)));
            });
        });
        availabilityForm.classList.add("search-panel");
        content.replaceChildren(link("← All hotels","hotels.html","inline-link"),
            el("div",{class:"detail-heading"},el("p",{class:"eyebrow"},hotel.category+" · "+hotel.star_rating+" stars"),el("h1",{},hotel.name),
                el("p",{class:"muted"},[hotel.location,hotel.city,hotel.country].join(", "))),
            el("div",{class:"detail-layout"},el("div",{},linkImage(photoFor(hotel),hotelPath(id),hotel.name),el("h2",{},"About this hotel"),el("p",{},hotel.description),
                el("h2",{},"Amenities"),el("div",{class:"amenity-list"},(hotel.amenities || []).map(item=>el("span",{class:"badge"},item.name)))),
                el("aside",{class:"panel"},el("h2",{},"Hotel information"),el("p",{},hotel.address),el("p",{},hotel.contact_number),el("p",{},hotel.email),
                    el("p",{},hotel.total_rooms+" rooms"),el("strong",{},hotel.min_price == null ? "See available rooms" : "From "+money(hotel.min_price)+" per night"))),
            el("section",{class:"section"},el("h2",{},"Find your room"),availabilityForm,result));
        if(params.has("check_in") && params.has("check_out")) { availabilityForm.requestSubmit(); return; }
        await load(result,async()=>{
            const data=await hotels.rooms(id,{status:"available",per_page:100});
            roomResults(result,data.items.filter(room=>room.status==="available").map(room=>roomCard(room)));
        });
    });
}
export function roomListing(main) {
    const results=el("div",{class:"room-list"});
    let filters={status:"available"};
    async function refresh(page=1) {
        await load(results,async()=>{
            const data=await rooms.list({...filters,page,per_page:12});
            roomResults(results,data.items.filter(room=>room.status==="available").map(room=>roomCard(room)));
            pagination(results,data,refresh);
        });
    }
    const filter=form([field("room_type","Room type",{placeholder:"Any room type"}),field("guests","Guests",{type:"number",min:1,max:50}),
        field("max_price","Maximum nightly rate",{type:"number",min:1}),field("sort","Sort by",{choices:[{value:"price_asc",label:"Lowest price"},{value:"price_desc",label:"Highest price"},{value:"occupancy_desc",label:"Capacity"}]})],
        "Find rooms",async data=>{filters={...data,status:"available"};await refresh();});
    filter.classList.add("search-panel");
    main.append(el("section",{class:"listing-intro"},el("div",{class:"container"},el("p",{class:"eyebrow"},"Rest, recharge, explore"),el("h1",{},"Find your room"))),
        el("section",{class:"container section"},filter,results));
    refresh();
}
