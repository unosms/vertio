export function isFiberSplitAtAsset(connections = [], resolveSplitterPortContext) {
    if (typeof resolveSplitterPortContext !== "function") {
        return false;
    }

    return (connections || []).some((conn) => {
        if (String(conn?.otherType || "").trim().toUpperCase() !== "SPLITTER_PORT") {
            return false;
        }
        const context = resolveSplitterPortContext(Number(conn?.otherId));
        return Number(context?.port?.port_no) === 0;
    });
}
