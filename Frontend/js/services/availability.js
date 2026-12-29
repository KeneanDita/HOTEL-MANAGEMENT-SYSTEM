import { api } from "../api.js";
export const availability = query => api("/availability", {query});
