import test from "node:test";
import assert from "node:assert/strict";

import { isFiberSplitAtAsset } from "../../resources/js/map/services/fiberSplitStatus.js";

test("marks split only when the splitter input port belongs to the current asset", () => {
    const connections = [
        { otherType: "SPLITTER_PORT", otherId: 101 },
        { otherType: "FIBER", otherId: 202 },
    ];
    const resolveSplitterPortContext = (portId) => {
        if (Number(portId) === 101) {
            return { port: { port_no: 0 } };
        }
        return null;
    };

    assert.equal(isFiberSplitAtAsset(connections, resolveSplitterPortContext), true);
});

test("ignores upstream splitter ports that are not in the current asset", () => {
    const connections = [{ otherType: "SPLITTER_PORT", otherId: 101 }];
    const resolveSplitterPortContext = () => null;

    assert.equal(isFiberSplitAtAsset(connections, resolveSplitterPortContext), false);
});

test("does not mark splitter output links as local splits", () => {
    const connections = [{ otherType: "SPLITTER_PORT", otherId: 101 }];
    const resolveSplitterPortContext = () => ({ port: { port_no: 1 } });

    assert.equal(isFiberSplitAtAsset(connections, resolveSplitterPortContext), false);
});
