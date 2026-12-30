import { managementPage, managementDashboard } from "./admin.js";
export function managerPage(main,page,account) {
    if(page==="dashboard")managementDashboard(main,account);
    else managementPage(main,page,account);
}
