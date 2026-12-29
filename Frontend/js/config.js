export const ROOT = new URL("../", import.meta.url);
export const API_BASE_URL = location.port === "8000" ? new URL("/api", location.origin).href : "http://localhost:8000/api";
