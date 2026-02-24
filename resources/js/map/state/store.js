export const mapStore = {
    ui: {
        cabinetClosureFiberView: "spliced",
    },
};

export function setCabinetClosureFiberView(viewKey) {
    mapStore.ui.cabinetClosureFiberView = String(viewKey || "spliced")
        .trim()
        .toLowerCase();
}

export function getCabinetClosureFiberView() {
    return mapStore.ui.cabinetClosureFiberView || "spliced";
}

