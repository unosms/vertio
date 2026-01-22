export const TOOL_LABELS = {
    site: "Add Site",
    manhole: "Add Manhole",
    tower: "Add Tower",
    building: "Add Building",
    move: "Move Asset",
    cable: "Draw Cable",
    "connect-ports": "Connect Ports",
};

export const SIDEBAR_TOOL_LABELS = {
    layers: "Layers",
    info: "Info",
    manual: "User Manual",
    edit: "Add / Edit",
    connect: "Connect / Splice",
    reports: "Reports",
    settings: "Settings",
};

export const LAYER_GROUPS = {
    sites: ["sites"],
    manholes: ["manholes"],
    towers: ["towers"],
    buildings: ["buildings"],
    cables: ["cables", "cables-highlight"],
};

export const PIN_COLORS = {
    site: "#f97316",
    manhole: "#0f766e",
    tower: "#22c55e",
    building: "#2563eb",
};

export const DEFAULT_CONN_COLOR = "#2563eb";

export const FIBER_COLORS = [
    { label: "Blue", value: "#2563eb" },
    { label: "Orange", value: "#f97316" },
    { label: "Green", value: "#22c55e" },
    { label: "Brown", value: "#92400e" },
    { label: "Slate", value: "#64748b" },
    { label: "White", value: "#f8fafc" },
    { label: "Red", value: "#ef4444" },
    { label: "Black", value: "#111827" },
    { label: "Yellow", value: "#facc15" },
    { label: "Violet", value: "#8b5cf6" },
    { label: "Rose", value: "#f43f5e" },
    { label: "Aqua", value: "#06b6d4" },
];

export const COLOR_SWATCHES = {
    blue: "#2563eb",
    orange: "#f97316",
    green: "#22c55e",
    brown: "#92400e",
    slate: "#64748b",
    white: "#f8fafc",
    red: "#ef4444",
    black: "#111827",
    yellow: "#facc15",
    violet: "#8b5cf6",
    rose: "#f43f5e",
    aqua: "#06b6d4",
};

export const PIN_PATH =
    "M32 2C21 2 12 11 12 22C12 36.5 32 62 32 62C32 62 52 36.5 52 22C52 11 43 2 32 2Z";

export const ASSET_OPTION_TYPES = ["tower", "manhole", "building"];

export const ASSET_OPTION_LABELS = {
    tower: "Towers",
    manhole: "Manholes",
    building: "Buildings",
};

export const ASSET_LAYER_KEYS = {
    site: "sites",
    manhole: "manholes",
    tower: "towers",
    building: "buildings",
};
