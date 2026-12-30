import { ROOT } from "./config.js";
export const href = path => new URL(path, ROOT).href;
export function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
        if (value == null || value === false) continue;
        if (key.startsWith("on")) node.addEventListener(key.slice(2), value);
        else if (key === "class") node.className = value;
        else node.setAttribute(key, value === true ? "" : String(value));
    }
    for (const child of children.flat(Infinity)) {
        if (child != null && child !== false) node.append(child instanceof Node ? child : document.createTextNode(String(child)));
    }
    return node;
}
export const link = (label, path, className = "") => el("a", {href: href(path), class: className}, label);
export const button = (label, action, className = "button") => el("button", {type:"button", class:className, onclick:action}, label);
export const title = text => String(text ?? "").replaceAll("_", " ").replace(/^./, c => c.toUpperCase());
export const money = value => Number(value || 0).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
export const today = () => new Date().toLocaleDateString("en-CA");
export function notify(message, kind = "success") {
    const region = document.querySelector("#notifications");
    if (!region) return;
    const toast = el("div", {class:"toast " + kind, role: kind === "error" ? "alert" : "status"}, message);
    toast.append(button("Dismiss", () => toast.remove(), "text-button"));
    region.append(toast);
    setTimeout(() => toast.remove(), 7000);
}
export function state(container, message, retry) {
    container.replaceChildren(el("div", {class:"state", role:"status"}, el("p", {}, message), retry && button("Try again", retry)));
}
export async function load(container, task) {
    state(container, "Loading…");
    try { await task(); } catch (error) {
        state(container, error.message, () => load(container, task));
    }
}
export const badge = status => el("span", {class:"badge " + status}, title(status));
export function field(name, label, options = {}) {
    const {choices, value, ...attrs} = options;
    const input = choices ? el("select", {name, ...attrs}, choices.map(choice => {
        const item = typeof choice === "object" ? choice : {value:choice, label:title(choice)};
        return el("option", {value:item.value}, item.label);
    })) : el(attrs.type === "textarea" ? "textarea" : "input", {name, ...attrs});
    if (value != null) input.value = value;
    return el("label", {class:"field"}, el("span", {}, label, attrs.required && " *"), input,
        el("small", {class:"field-error", "aria-live":"polite"}));
}
export function form(fields, label, submit) {
    const node = el("form", {class:"form"}, fields, el("p", {class:"form-error", role:"alert"}), el("button", {class:"button", type:"submit"}, label));
    node.addEventListener("submit", async event => {
        event.preventDefault();
        const control = node.querySelector('[type="submit"]');
        if (control.disabled) return;
        control.disabled = true;
        node.querySelector(".form-error").textContent = "";
        node.querySelectorAll(".field-error").forEach(item => item.textContent = "");
        try { await submit(Object.fromEntries(new FormData(node)), node); }
        catch (error) {
            node.querySelector(".form-error").textContent = error.message;
            for (const [name, message] of Object.entries(error.errors || {})) {
                const input = node.elements.namedItem(name);
                input?.closest(".field")?.querySelector(".field-error")?.replaceChildren(message);
            }
        } finally { control.disabled = false; }
    });
    return node;
}
export function modal(heading, content) {
    const dialog = el("dialog", {class:"dialog", "aria-label":heading}, el("div", {class:"section-head"}, el("h2", {}, heading), button("Close", () => dialog.close(), "text-button")), content);
    document.body.append(dialog);
    dialog.addEventListener("close", () => dialog.remove());
    dialog.showModal();
    return dialog;
}
export function confirmAction(message, action) {
    const dialog = modal("Confirm action", el("div", {}, el("p", {}, message), button("Confirm", async event => {
        event.currentTarget.disabled = true;
        try { await action(); dialog.close(); } catch (error) { notify(error.message, "error"); event.currentTarget.disabled = false; }
    })));
    return dialog;
}

