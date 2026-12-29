import { api } from "../api.js";
export const hotels = {
    list: (query, signal) => api("/hotels", { query, signal }),
    get: id => api("/hotels/" + id),
    rooms: (id, query) => api("/hotels/" + id + "/rooms", { query }),
    available: (id, query) => api("/hotels/" + id + "/available-rooms", { query })
};
