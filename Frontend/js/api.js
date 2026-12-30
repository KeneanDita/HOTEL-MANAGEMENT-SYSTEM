import { API_BASE_URL } from "./config.js";

let csrfToken = "";
export class ApiError extends Error {
    constructor(message, status = 0, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
    }
}
export async function api(path, { method = "GET", body, query, signal } = {}) {
    const url = new URL(API_BASE_URL + path);
    for (const [key, value] of Object.entries(query || {})) {
        if (value !== "" && value != null) url.searchParams.set(key, value);
    }
    const headers = { Accept: "application/json" };
    if (body && !(body instanceof FormData)) headers["Content-Type"] = "application/json";
    if (!["GET", "HEAD"].includes(method) && csrfToken) headers["X-CSRF-Token"] = csrfToken;
    let response;
    try {
        response = await fetch(url, { method, headers, credentials: "include", signal,
            body: body instanceof FormData ? body : body === undefined ? undefined : JSON.stringify(body) });
    } catch (error) {
        if (error.name === "AbortError") throw error;
        throw new ApiError("Unable to reach the server. Check your connection and try again.");
    }
    const result = await response.json().catch(() => null);
    if (!response.ok || !result?.success) {
        if(response.status===401 && !path.startsWith("/auth/")) window.dispatchEvent(new Event("session-expired"));
        throw new ApiError(response.status >= 500 ? "The server is unavailable. Please try again." :
            result?.message || "The request could not be completed.", response.status, result?.data?.errors);
    }
    if (result.data?.csrf_token) csrfToken = result.data.csrf_token;
    return result.data;
}
export function clearToken() { csrfToken = ""; }

