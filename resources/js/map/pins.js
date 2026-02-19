import { PIN_COLORS, PIN_PATH } from "./constants.js";

function drawSiteInner(ctx, color) {
    ctx.fillStyle = color;
    const triangle = new Path2D("M32 13L24 29H40Z");
    ctx.fill(triangle);
    ctx.fillRect(27, 29, 10, 4);
}

function drawManholeInner(ctx, color) {
    ctx.strokeStyle = color;
    ctx.lineWidth = 2.4;
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    ctx.beginPath();
    ctx.arc(32, 22, 7, 0, Math.PI * 2);
    ctx.stroke();
    ctx.beginPath();
    ctx.moveTo(25, 22);
    ctx.lineTo(39, 22);
    ctx.moveTo(32, 15);
    ctx.lineTo(32, 29);
    ctx.stroke();
}

function drawBuildingInner(ctx, color) {
    ctx.fillStyle = color;
    ctx.fillRect(23, 13, 18, 20);
    ctx.fillStyle = "rgba(255,255,255,0.9)";
    ctx.fillRect(26, 16, 3, 3);
    ctx.fillRect(35, 16, 3, 3);
    ctx.fillRect(26, 21, 3, 3);
    ctx.fillRect(35, 21, 3, 3);
    ctx.fillRect(30, 26, 4, 7);
}

function drawTowerInner(ctx, color) {
    ctx.strokeStyle = color;
    ctx.lineWidth = 2.6;
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    ctx.beginPath();
    ctx.moveTo(32, 11);
    ctx.lineTo(32, 32.5);
    ctx.stroke();

    ctx.beginPath();
    ctx.moveTo(25, 22.5);
    ctx.lineTo(39, 22.5);
    ctx.stroke();

    ctx.beginPath();
    ctx.arc(32, 11, 4, 0, Math.PI);
    ctx.stroke();
}

function clampChannel(value, min = 0, max = 255) {
    return Math.min(max, Math.max(min, value));
}

function hexToRgb(hex) {
    const value = hex.replace("#", "");
    if (value.length !== 6) {
        return null;
    }
    const intValue = Number.parseInt(value, 16);
    if (Number.isNaN(intValue)) {
        return null;
    }
    return {
        r: (intValue >> 16) & 255,
        g: (intValue >> 8) & 255,
        b: intValue & 255,
    };
}

function rgbToHex(r, g, b) {
    return (
        "#" +
        [r, g, b]
            .map((channel) => clampChannel(channel).toString(16).padStart(2, "0"))
            .join("")
    );
}

function adjustColor(hex, amount) {
    const rgb = hexToRgb(hex);
    if (!rgb) {
        return hex;
    }
    return rgbToHex(rgb.r + amount, rgb.g + amount, rgb.b + amount);
}

export function withAlpha(hex, alpha) {
    const rgb = hexToRgb(hex);
    if (!rgb) {
        return hex;
    }
    const safeAlpha = Math.max(0, Math.min(1, alpha));
    return `rgba(${rgb.r}, ${rgb.g}, ${rgb.b}, ${safeAlpha})`;
}

export function createPinImageData(color, drawInner) {
    const size = 64;
    const canvas = document.createElement("canvas");
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext("2d");
    if (!ctx) return null;

    const base = color;
    const darker = adjustColor(base, -22);
    const lighter = adjustColor(base, 18);
    const glyphColor = adjustColor(base, -32);
    const pinPath = new Path2D(PIN_PATH);

    ctx.save();
    ctx.shadowColor = "rgba(15, 23, 42, 0.35)";
    ctx.shadowBlur = 12;
    ctx.shadowOffsetY = 6;
    ctx.fillStyle = darker;
    ctx.fill(pinPath);
    ctx.restore();

    const gradient = ctx.createLinearGradient(32, 6, 32, 54);
    gradient.addColorStop(0, lighter);
    gradient.addColorStop(1, darker);
    ctx.fillStyle = gradient;
    ctx.strokeStyle = "rgba(255,255,255,0.85)";
    ctx.lineWidth = 2.2;
    ctx.fill(pinPath);
    ctx.stroke(pinPath);

    ctx.save();
    ctx.globalAlpha = 0.28;
    ctx.beginPath();
    ctx.ellipse(32, 14, 10, 6, 0, 0, Math.PI * 2);
    ctx.fillStyle = "#ffffff";
    ctx.fill();
    ctx.restore();

    ctx.beginPath();
    ctx.arc(32, 23, 12, 0, Math.PI * 2);
    ctx.fillStyle = "rgba(255,255,255,0.96)";
    ctx.fill();
    ctx.strokeStyle = "rgba(15, 23, 42, 0.12)";
    ctx.lineWidth = 1;
    ctx.stroke();

    drawInner(ctx, glyphColor);
    return ctx.getImageData(0, 0, size, size);
}

export const PIN_ICONS = [
    {
        id: "pin-site",
        color: PIN_COLORS.site,
        drawInner: drawSiteInner,
    },
    {
        id: "pin-manhole",
        color: PIN_COLORS.manhole,
        drawInner: drawManholeInner,
    },
    {
        id: "pin-tower",
        color: PIN_COLORS.tower,
        drawInner: drawTowerInner,
    },
    {
        id: "pin-building",
        color: PIN_COLORS.building,
        drawInner: drawBuildingInner,
    },
];
