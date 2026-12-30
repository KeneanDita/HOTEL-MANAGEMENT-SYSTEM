export const ROOT = new URL("../", import.meta.url);
export const API_BASE_URL = ["5500","5173","3000","8080"].includes(location.port) && ["localhost","127.0.0.1"].includes(location.hostname) ? "http://localhost:8000/api" : new URL("/api",location.origin).href;

