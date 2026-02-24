export function byId(id, root = document) {
    return root?.getElementById(id) || null;
}

export function closest(el, selector) {
    return el?.closest?.(selector) || null;
}

