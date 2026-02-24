import { getCabinetClosureFiberView } from "./store.js";

export function selectCabinetClosureFiberView() {
    const key = String(getCabinetClosureFiberView() || "")
        .trim()
        .toLowerCase();
    if (key === "all") {
        return "all";
    }
    if (key === "split" || key === "splitted") {
        return "split";
    }
    if (key === "empty") {
        return "empty";
    }
    return "spliced";
}
