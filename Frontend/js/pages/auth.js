import { api } from "../api.js";
import { authenticate, afterLogin } from "../auth.js";
import { el, field, form, link, button, notify, load } from "../ui.js";
function password(name,label,autocomplete) {
    const wrapper = field(name,label,{type:"password",required:true,autocomplete,minlength:autocomplete === "current-password" ? 1 : 8});
    const input = wrapper.querySelector("input");
    input.id = name;
    const icon = el("span",{class:"password-eye","aria-hidden":"true"},el("span",{class:"password-eye-slash"}));
    const toggle = button(icon,() => {
        const visible = input.type === "password";
        input.type = visible ? "text" : "password";
        toggle.setAttribute("aria-label",(visible ? "Hide " : "Show ") + label.toLowerCase());
        toggle.setAttribute("aria-pressed",String(visible));
    },"password-toggle");
    toggle.setAttribute("aria-label","Show "+label.toLowerCase());
    toggle.setAttribute("aria-controls",input.id);
    toggle.setAttribute("aria-pressed","false");
    return el("div",{class:"password-field"},wrapper,toggle);
}
export function authPage(main, mode) {
    const register = mode === "register";
    const next = new URLSearchParams(location.search).get("next");
    const alternate = (register ? "login.html" : "register.html") + (next ? "?next=" + encodeURIComponent(next) : "");
    const fields = [
        register && field("full_name","Full name",{required:true,minlength:2,maxlength:150,autocomplete:"name"}),
        field("email","Email address",{type:"email",required:true,autocomplete:"email"}),
        password("password","Password",register ? "new-password" : "current-password"),
        register && password("password_confirmation","Confirm password","new-password"),
        register && field("phone","Phone number",{type:"tel",autocomplete:"tel",maxlength:30})
    ].filter(Boolean);
    const signIn = form(fields,register ? "Create account" : "Sign in",async data => {
        if (register && data.password !== data.password_confirmation) throw new Error("Passwords must match.");
        afterLogin(await authenticate(mode,data));
    });
    main.append(el("section",{class:"auth-layout container"},el("p",{class:"eyebrow"},"Your stay starts here"),
        el("h1",{},register ? "Create your account" : "Welcome back"),
        el("p",{class:"muted"},register ? "Create an account to reserve rooms and manage your stays." : "Sign in to access your account."),
        new URLSearchParams(location.search).has("expired") ? el("p",{role:"status",class:"form-error"},"Your session expired. Sign in again to continue.") : null,
        signIn,el("p",{class:"auth-switch"},register ? "Already registered? " : "New here? ",
        link(register ? "Sign in" : "Create an account",alternate,"inline-link"))));
}
export function profilePage(main) {
    main.append(el("h1",{},"My profile"));
    const content = el("div",{class:"grid"});
    main.append(content);
    load(content,async () => {
        const profile = await api("/users/profile");
        const details = form([
            field("full_name","Full name",{required:true,value:profile.full_name,minlength:2,maxlength:150}),
            field("email","Email address",{type:"email",value:profile.email,disabled:true}),
            field("phone","Phone number",{type:"tel",value:profile.phone,maxlength:30}),
            field("address","Address",{value:profile.address,maxlength:255})
        ],"Save changes",async data => {
            await api("/users/profile",{method:"PUT",body:data});
            notify("Profile updated.");
        });
        const change = form([password("current_password","Current password","current-password"),
            password("new_password","New password","new-password"),password("new_password_confirmation","Confirm new password","new-password")],
            "Update password",async (data,node) => {
                if (data.new_password !== data.new_password_confirmation) throw new Error("Passwords must match.");
                await api("/users/password",{method:"PUT",body:data});
                node.reset();
                notify("Password updated.");
            });
        content.replaceChildren(el("section",{class:"panel"},el("h2",{},"Personal information"),details),
            el("section",{class:"panel"},el("h2",{},"Change password"),change));
    });
}
