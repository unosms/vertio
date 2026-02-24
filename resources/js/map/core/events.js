export function bindMapPointerEvents({
    map,
    onClick,
    onMouseDown,
    onTouchStart,
    onDoubleClick,
    onContextMenu,
} = {}) {
    if (!map) {
        return;
    }
    if (onClick) {
        map.on("click", onClick);
    }
    if (onMouseDown) {
        map.on("mousedown", onMouseDown);
    }
    if (onTouchStart) {
        map.on("touchstart", onTouchStart);
    }
    if (onDoubleClick) {
        map.on("dblclick", onDoubleClick);
    }
    if (onContextMenu) {
        map.on("contextmenu", onContextMenu);
    }
}

export function bindMapLifecycleEvents({ map, onZoom, onLoad } = {}) {
    if (!map) {
        return;
    }
    if (onZoom) {
        map.on("zoom", onZoom);
    }
    if (onLoad) {
        map.on("load", onLoad);
    }
}

