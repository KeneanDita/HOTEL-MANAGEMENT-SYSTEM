import { api } from "../api.js";
export const dashboard = query => api("/dashboard",{query});
