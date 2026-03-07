import test from "node:test";
import assert from "node:assert/strict";
import {
    CONTINUE_MODE_NEW_SPECS,
    CONTINUE_MODE_SAME_SPECS,
    DEST_FIBER_STATUS_AVAILABLE,
    DEST_FIBER_STATUS_OCCUPIED,
    DEST_FIBER_STATUS_RESERVED,
    buildDestinationFiberInventory,
    countAvailableFibers,
    normalizeContinueMode,
    selectAutoSameSpecsFiber,
} from "../../resources/js/map/services/fiberConnections.js";

test("normalizes continue mode values", () => {
    assert.equal(normalizeContinueMode("same_specs"), CONTINUE_MODE_SAME_SPECS);
    assert.equal(normalizeContinueMode("NEW_SPECS"), CONTINUE_MODE_NEW_SPECS);
    assert.equal(normalizeContinueMode("unexpected"), CONTINUE_MODE_SAME_SPECS);
});

test("buildDestinationFiberInventory assigns AVAILABLE/OCCUPIED/RESERVED statuses", () => {
    const cables = [
        {
            id: 10,
            name: "CBL-010",
            fibers: [
                { id: 1001, tube_no: 1, local_no: 1, color: "Blue" },
                { id: 1002, tube_no: 1, local_no: 2, color: "Orange" },
                {
                    id: 1003,
                    tube_no: 1,
                    local_no: 3,
                    color: "Green",
                    closure_id: 88,
                },
            ],
        },
    ];

    const inventory = buildDestinationFiberInventory({
        cables,
        assignedFiberIds: new Set([1003]),
        canAcceptConnection: (_type, id) => Number(id) !== 1002,
        endpointType: "SPLITTER_PORT",
    });

    const byId = new Map(inventory.map((row) => [row.fiberId, row]));
    assert.equal(byId.get(1001)?.status, DEST_FIBER_STATUS_AVAILABLE);
    assert.equal(byId.get(1002)?.status, DEST_FIBER_STATUS_OCCUPIED);
    assert.equal(byId.get(1003)?.status, DEST_FIBER_STATUS_RESERVED);
    assert.equal(countAvailableFibers(inventory), 1);
});

test("buildDestinationFiberInventory keeps closure-assigned spliced fibers available", () => {
    const cables = [
        {
            id: 11,
            name: "CBL-011",
            fibers: [{ id: 1101, tube_no: 1, local_no: 1, closure_id: 77 }],
        },
    ];

    const inventory = buildDestinationFiberInventory({
        cables,
        assignedFiberIds: new Set(),
        canAcceptConnection: () => true,
        endpointType: "SPLITTER_PORT",
        isFiberSpliced: (fiberId) => Number(fiberId) === 1101,
    });

    assert.equal(inventory[0]?.status, DEST_FIBER_STATUS_AVAILABLE);
    assert.equal(countAvailableFibers(inventory), 1);
});

test("buildDestinationFiberInventory keeps dropped fibers available when capacity allows", () => {
    const cables = [
        {
            id: 12,
            name: "CBL-012",
            fibers: [{ id: 1201, tube_no: 1, local_no: 1, status: "dropped" }],
        },
    ];

    const inventory = buildDestinationFiberInventory({
        cables,
        assignedFiberIds: new Set(),
        canAcceptConnection: () => true,
        endpointType: "SPLITTER_PORT",
    });

    assert.equal(inventory[0]?.status, DEST_FIBER_STATUS_AVAILABLE);
    assert.equal(countAvailableFibers(inventory), 1);
});

test("SAME_SPECS auto-map picks matching tube/core instead of last core", () => {
    const rows = [
        {
            fiberId: 199,
            cableId: 77,
            tubeNo: 6,
            coreNo: 6,
            status: DEST_FIBER_STATUS_AVAILABLE,
        },
        {
            fiberId: 101,
            cableId: 77,
            tubeNo: 1,
            coreNo: 1,
            status: DEST_FIBER_STATUS_AVAILABLE,
        },
    ];

    const picked = selectAutoSameSpecsFiber(rows, { tubeNo: 1, coreNo: 1 });

    assert.equal(picked?.fiberId, 101);
    assert.equal(picked?.tubeNo, 1);
    assert.equal(picked?.coreNo, 1);
});

test("SAME_SPECS auto-map prefers preferred cable when multiple exact matches exist", () => {
    const rows = [
        {
            fiberId: 201,
            cableId: 11,
            tubeNo: 1,
            coreNo: 1,
            status: DEST_FIBER_STATUS_AVAILABLE,
        },
        {
            fiberId: 202,
            cableId: 22,
            tubeNo: 1,
            coreNo: 1,
            status: DEST_FIBER_STATUS_AVAILABLE,
        },
    ];

    const picked = selectAutoSameSpecsFiber(
        rows,
        { tubeNo: 1, coreNo: 1 },
        { preferredCableId: 22 },
    );

    assert.equal(picked?.fiberId, 202);
    assert.equal(picked?.cableId, 22);
});

test("SAME_SPECS auto-map returns null when exact destination core is unavailable", () => {
    const rows = [
        {
            fiberId: 301,
            cableId: 15,
            tubeNo: 1,
            coreNo: 1,
            status: DEST_FIBER_STATUS_OCCUPIED,
        },
        {
            fiberId: 302,
            cableId: 15,
            tubeNo: 2,
            coreNo: 1,
            status: DEST_FIBER_STATUS_AVAILABLE,
        },
    ];

    const picked = selectAutoSameSpecsFiber(rows, { tubeNo: 1, coreNo: 1 });

    assert.equal(picked, null);
});
