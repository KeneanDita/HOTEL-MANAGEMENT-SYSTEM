import { api } from "../api.js";
export const rooms = {
    list: (query, signal) => api("/rooms", {query, signal}),
    get: id => api("/rooms/" + id)
};
