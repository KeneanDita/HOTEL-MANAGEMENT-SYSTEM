import { api } from "../api.js";
export const amenities = {
    list: query => api("/amenities",{query}),
    hotel: id => api("/hotels/"+id+"/amenities"),
    assign: (id,amenity_ids) => api("/hotels/"+id+"/amenities",{method:"PUT",body:{amenity_ids}})
};
