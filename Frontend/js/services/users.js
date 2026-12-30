import { api } from "../api.js";
export const users = {
    list: query => api("/users",{query}),
    get: id => api("/users/"+id),
    assignments: id => api("/users/"+id+"/hotels"),
    assign: (id,hotel_ids) => api("/users/"+id+"/hotels",{method:"PUT",body:{hotel_ids}})
};
