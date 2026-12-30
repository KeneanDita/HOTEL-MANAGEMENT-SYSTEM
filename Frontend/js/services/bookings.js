import { api } from "../api.js";
export const bookings = {
    list: query => api("/bookings",{query}),
    get: id => api("/bookings/"+id),
    create: body => api("/bookings",{method:"POST",body}),
    update: (id,body) => api("/bookings/"+id,{method:"PUT",body}),
    status: (id,status) => api("/bookings/"+id+"/status",{method:"PATCH",body:{status}}),
    cancel: id => api("/bookings/"+id,{method:"DELETE"})
};
