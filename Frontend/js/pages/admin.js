import { api } from "../api.js";
import { dashboard } from "../services/dashboard.js";
import { bookings } from "../services/bookings.js";
import { el, field, form, button, link, load, state, modal, confirmAction, notify, title, badge, money } from "../ui.js";
const statuses={hotels:["active","inactive"],rooms:["available","maintenance","inactive"],users:["active","inactive","suspended"],bookings:["pending","confirmed","cancelled","completed"]};
const choice=(value,label=value)=>({value,label});
const empty=label=>choice("",label);
const labels={hotels:"hotel",rooms:"room",users:"user",amenities:"amenity",bookings:"reservation"};
const columns={
    hotels:[["name","Hotel"],["city","City"],["category","Category"],["star_rating","Stars"],["status","Status"]],
    rooms:[["room_number","Room"],["hotel_name","Hotel"],["room_type","Type"],["max_occupancy","Capacity"],["price_per_night","Nightly rate"],["status","Status"]],
    users:[["full_name","Name"],["email","Email"],["role","Role"],["status","Status"]],
    amenities:[["name","Amenity"],["description","Description"]],
    bookings:[["id","Reference"],["customer_name","Guest"],["hotel_name","Hotel"],["check_in_date","Check-in"],["check_out_date","Check-out"],["total_price","Total"],["status","Status"]]
};
const display=(key,value)=>key==="status"?badge(value):["price_per_night","total_price"].includes(key)?money(value):value ?? "—";
function labelFor(type){return labels[type];}
function heading(main,name,description,action){
    main.append(el("div",{class:"section-head management-heading"},el("div",{},el("p",{class:"eyebrow"},"Luma operations"),el("h1",{},name),el("p",{class:"muted"},description)),action));
}
async function all(path,query={}) {
    const output=[];let page=1;
    while(true){
        const data=await api(path,{query:{...query,page,per_page:100}});
        if(Array.isArray(data))return data;
        output.push(...data.items);
        if(page>=data.pagination.total_pages)return output;
        page++;
    }
}
function hotelOptions(list){return list.map(h=>choice(h.id,h.name));}
function text(name,label,record,attrs={}){return field(name,label,{value:record?.[name]??"",...attrs});}
function select(name,label,record,choices,attrs={}){return field(name,label,{value:record?.[name]??choices[0]?.value??choices[0],choices,...attrs});}
function editorFields(type,record,hotelList,customerList){
    const required={required:true};
    const status=()=>select("status","Status",record,statuses[type]);
    if(type==="hotels")return [
        text("name","Hotel name",record,{...required,maxlength:150}),text("description","Description",record,{type:"textarea",maxlength:5000}),
        text("location","Location",record,required),text("address","Address",record,required),text("city","City",record,required),text("country","Country",record,required),
        text("contact_number","Contact number",record,{type:"tel",...required}),text("email","Email",record,{type:"email",...required}),
        text("category","Category",record,required),text("star_rating","Star rating",record,{type:"number",min:1,max:5,...required}),status()
    ];
    if(type==="rooms")return [
        select("hotel_id","Hotel",record,hotelOptions(hotelList),required),text("room_number","Room number",record,{...required,maxlength:30}),
        text("room_type","Room type",record,required),text("description","Description",record,{type:"textarea"}),
        text("max_occupancy","Maximum occupancy",record,{type:"number",min:1,max:50,...required}),text("bed_configuration","Bed configuration",record,required),
        text("price_per_night","Price per night",record,{type:"number",min:.01,step:.01,...required}),status()
    ];
    if(type==="users")return [
        text("full_name","Full name",record,required),text("email","Email",record,{type:"email",...required}),
        !record&&text("password","Password",null,{type:"password",minlength:8,...required}),
        select("role","Role",record,["customer","manager","admin"]),text("phone","Phone",record,{type:"tel"}),text("address","Address",record),status()
    ].filter(Boolean);
    if(type==="amenities")return [text("name","Name",record,required),text("description","Description",record,{type:"textarea"}),text("icon","Icon identifier",record)];
    return [
        !record&&select("customer_id","Customer",record,customerList.map(c=>choice(c.id,c.full_name+" · "+c.email)),required),
        text("room_id","Room ID",record,{type:"number",min:1,...required}),
        text("check_in_date","Check-in",record,{type:"date",...required}),
        text("check_out_date","Check-out",record,{type:"date",...required}),
        text("guests_count","Guests",record,{type:"number",min:1,max:50,...required}),
        text("special_requests","Special requests",record,{type:"textarea"})
    ].filter(Boolean);
}
async function editRecord(type,item,account,hotelList,refresh){
    try{
        const record=item?await api("/"+type+"/"+item.id):null;
        const customers=type==="bookings"&&!record?await all("/users",{role:"customer",status:"active"}):[];
        const fields=editorFields(type,record,hotelList,customers);
        if(type==="hotels") {
            const upload=field("image","Hotel image",{type:"file",accept:"image/jpeg,image/png,image/webp"});
            const preview=el("img",{class:"upload-preview",alt:"Selected hotel image preview",hidden:true});
            upload.querySelector("input").addEventListener("change",event=>{
                if(preview.src.startsWith("blob:"))URL.revokeObjectURL(preview.src);
                const file=event.target.files[0];preview.hidden=!file;
                if(file)preview.src=URL.createObjectURL(file);
            });
            upload.append(preview);fields.push(upload);
        }
        const editor=form(fields,record?"Save changes":"Create "+labelFor(type),async(values,node)=>{
            const image=node.elements.namedItem("image")?.files[0];
            delete values.image;
            if(image&&(!["image/jpeg","image/png","image/webp"].includes(image.type)||image.size>5*1024*1024))throw new Error("Choose a JPEG, PNG or WebP image no larger than 5 MB.");
            if(type==="bookings"&&values.check_out_date<=values.check_in_date)throw new Error("Check-out must follow check-in.");
            if(type==="hotels"&&image&&!record){
                const body=new FormData();for(const [key,value] of Object.entries(values))body.append(key,value);body.append("image",image);
                await api("/hotels",{method:"POST",body});
            }else{
                const saved=await api("/"+type+(record?"/"+record.id:""),{method:record?"PUT":"POST",body:values});
                if(type==="hotels"&&image){const body=new FormData();body.append("image",image);await api("/hotels/"+(record?.id||saved.id)+"/image",{method:"POST",body});}
            }
            dialog.close();notify(title(labelFor(type))+" saved.");await refresh();
        });
        const dialog=modal((record?"Edit ":"Create ")+labelFor(type),editor);
    }catch(error){notify(error.message,"error");}
}
function details(type,row){
    const content=el("div",{});
    modal(title(labelFor(type))+" details",content);
    load(content,async()=>{
        const record=await api("/"+type+"/"+row.id);
        const hidden=new Set(["password_hash","image_path","created_by"]);
        content.replaceChildren(el("dl",{class:"stay-summary"},Object.entries(record).filter(([key,value])=>!hidden.has(key)&&typeof value!=="object").map(([key,value])=>el("div",{class:"detail-pair"},el("dt",{},title(key)),el("dd",{},display(key,value))))));
    });
}
async function assignList(label,path,relatedPath,bodyKey,refresh){
    try{
        const [assigned,choices]=await Promise.all([api(path),all(relatedPath,relatedPath==="/users"?{role:"manager",status:"active"}:{})]);
        const values=Array.isArray(assigned)?assigned:(assigned.items||assigned.hotels||assigned.managers||assigned.amenities||[]);
        const selected=new Set(values.map(value=>String(value.id??value.hotel_id??value.manager_id??value.amenity_id??value)));
        const list=el("div",{class:"assignment-list"},choices.map(item=>el("label",{class:"assignment-choice"},el("input",{type:"checkbox",name:"ids",value:item.id,checked:selected.has(String(item.id))}),item.name||item.full_name)));
        const editor=form([list],"Save assignments",async(values,node)=>{
            const ids=new FormData(node).getAll("ids").map(Number);
            await api(path,{method:"PUT",body:{[bodyKey]:ids}});dialog.close();notify("Assignments updated.");await refresh();
        });
        const dialog=modal(label,editor);
    }catch(error){notify(error.message,"error");}
}
function actions(type,row,account,hotelList,refresh){
    const admin=account.role==="admin";
    const buttons=[button("Details",()=>details(type,row),"text-button")];
    if(type!=="bookings"||["pending","confirmed"].includes(row.status))buttons.push(button("Edit",()=>editRecord(type,row,account,hotelList,refresh),"text-button"));
    if(type==="bookings"){
        const transitions={pending:["confirmed","cancelled"],confirmed:["completed","cancelled"]};
        for(const status of transitions[row.status]||[])buttons.push(button(title(status),()=>confirmAction("Change reservation status to "+status+"?",async()=>{
            await bookings.status(row.id,status);notify("Reservation updated.");await refresh();
        }),"text-button"));
    }else{
        if(admin||type==="rooms")buttons.push(button("Delete",()=>confirmAction("Delete this "+labelFor(type)+"? Related records may prevent deletion.",async()=>{
            await api("/"+type+"/"+row.id,{method:"DELETE"});notify("Record removed.");await refresh();
        }),"text-button"));
        if(["hotels","rooms","users"].includes(type)&&(admin||type==="rooms"))buttons.push(button("Deactivate",()=>confirmAction("Deactivate this "+labelFor(type)+"?",async()=>{
            await api("/"+type+"/"+row.id,{method:"DELETE",query:{mode:"deactivate"}});notify("Record deactivated.");await refresh();
        }),"text-button"));
        if(type==="hotels"){
            buttons.push(button("Amenities",()=>assignList("Hotel amenities","/hotels/"+row.id+"/amenities","/amenities","amenity_ids",refresh),"text-button"));
            if(admin)buttons.push(button("Managers",()=>assignList("Assigned managers","/hotels/"+row.id+"/managers","/users","manager_ids",refresh),"text-button"));
        }
        if(type==="users"&&row.role==="manager")buttons.push(button("Hotels",()=>assignList("Assigned hotels","/users/"+row.id+"/hotels","/hotels","hotel_ids",refresh),"text-button"));
    }
    return el("div",{class:"actions"},buttons);
}
export async function managementPage(main,type,account){
    const admin=account.role==="admin";
    const content=el("div",{});
    const add=button("Create "+labelFor(type),()=>editRecord(type,null,account,hotelList,refresh));
    heading(main,title(type),"Manage "+(type==="bookings"?"guest reservations":type)+" across your properties.",(admin||["rooms","amenities"].includes(type))?add:null);
    main.append(content);
    let hotelList=[],filters={};
    const result=el("div",{});
    const count=el("p",{class:"muted","aria-live":"polite"});
    async function refresh(page=1){
        await load(result,async()=>{
            const query={...filters,page,per_page:15};
            if(type==="hotels"&&!admin)query.assigned=1;
            if(type==="rooms"&&!admin){if(!hotelList.length){state(result,"No hotels are assigned to your account.");return;}query.hotel_id=filters.hotel_id||hotelList[0].id;}
            const data=await api("/"+type,{query});
            const rows=Array.isArray(data)?data:data.items;
            count.textContent=(data.pagination?.total??rows.length)+" records";
            if(!rows.length){state(result,"No records match your filters.");return;}
            const table=el("table",{},el("thead",{},el("tr",{},columns[type].map(([,label])=>el("th",{scope:"col"},label)),el("th",{scope:"col"},"Actions"))),
                el("tbody",{},rows.map(row=>el("tr",{},columns[type].map(([key])=>el("td",{},display(key,row[key]))),el("td",{},actions(type,row,account,hotelList,()=>refresh(page)))))));
            result.replaceChildren(el("div",{class:"panel table-wrap"},table));
            if(data.pagination?.total_pages>1){
                const previous=button("Previous",()=>refresh(page-1),"text-button");previous.disabled=page===1;
                const next=button("Next",()=>refresh(page+1),"text-button");next.disabled=page>=data.pagination.total_pages;
                result.append(el("div",{class:"pagination"},previous,el("span",{},"Page "+page+" of "+data.pagination.total_pages),next));
            }
        });
    }
    await load(content,async()=>{
        if(["rooms","bookings","hotels"].includes(type))hotelList=await all("/hotels",admin?{}:{assigned:1});
        const filtersList=[];
        if(type!=="bookings")filtersList.push(field("q","Search",{placeholder:"Search "+type}));
        if(statuses[type])filtersList.push(field("status","Status",{choices:[empty("All statuses"),...statuses[type]]}));
        if(["rooms","bookings"].includes(type))filtersList.push(field("hotel_id","Hotel",{choices:type==="rooms"&&!admin?hotelOptions(hotelList):[empty("All hotels"),...hotelOptions(hotelList)]}));
        if(type==="users")filtersList.push(field("role","Role",{choices:[empty("All roles"),"admin","manager","customer"]}));
        if(type==="hotels")filtersList.push(field("sort","Sort",{choices:[choice("name_asc","Name A–Z"),choice("rating_desc","Star rating"),choice("newest","Newest")]}));
        if(type==="rooms")filtersList.push(field("sort","Sort",{choices:[choice("room_number_asc","Room number"),choice("price_asc","Price low to high"),choice("price_desc","Price high to low")]}));
        if(type==="bookings")filtersList.push(field("from_date","From",{type:"date"}),field("to_date","To",{type:"date"}));
        const filter=form(filtersList,"Apply filters",async values=>{filters=values;await refresh();});filter.classList.add("toolbar");
        content.replaceChildren(filter,count,result);
        await refresh();
    });
}
export function managementDashboard(main,account,reports=false){
    const admin=account.role==="admin";
    heading(main,reports?"Statistics and reports":"Overview",reports?"Live booking and revenue statistics.":"Monitor your properties, reservations and performance.");
    const content=el("div",{});main.append(content);
    load(content,async()=>{
        const stats=await dashboard();
        const metrics=Object.entries(stats).filter(([,value])=>typeof value==="number");
        content.replaceChildren(el("div",{class:"grid"},metrics.map(([key,value])=>el("article",{class:"metric"},el("span",{class:"muted"},title(key)),el("strong",{},key.includes("revenue")?money(value):value)))));
        const statusValues=metrics.filter(([key])=>/^(pending|confirmed|cancelled|completed)_/.test(key));
        const total=statusValues.reduce((sum,[,value])=>sum+value,0);
        const chart=el("section",{class:"panel management-chart"},el("h2",{},"Reservation status"),statusValues.map(([key,value])=>el("div",{class:"chart-row"},el("span",{},title(key)),el("progress",{max:total||1,value:value,"aria-label":title(key)}),el("strong",{},value))));
        content.append(chart);
        if(admin&&stats.users_by_role)content.append(el("section",{class:"panel management-chart"},el("h2",{},"Users by role"),el("div",{class:"grid"},Object.entries(stats.users_by_role).map(([role,count])=>el("div",{class:"metric"},title(role),el("strong",{},count))))));
        if(!admin&&stats.assigned_hotels)content.append(el("section",{class:"panel management-chart"},el("h2",{},"Assigned hotels"),stats.assigned_hotels.map(h=>el("p",{},h.name+" · "+h.city))));
        if(!reports)content.append(el("section",{class:"panel management-chart"},el("div",{class:"section-head"},el("h2",{},"Manage reservations"),link("View reservations",account.role+"/bookings.html","button")),el("p",{class:"muted"},"Review pending stays, manage guest requests and monitor booking status.")));
    });
}

