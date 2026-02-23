import test from "node:test";
import assert from "node:assert/strict";
import { resolveContinuationDropFiberIds } from "../../resources/js/map/continueDrop.js";

test("resolves selected drop rows by tube/core before id fallback", () => {
    const candidateFibers = [
        { id: 101, tube_no: 1, local_no: 1, color: "blue" },
        { id: 102, tube_no: 1, local_no: 2, color: "orange" },
        { id: 136, tube_no: 6, local_no: 6, color: "white" },
    ];

    const selectedRows = [
        // Stale id points to last fiber, but selected slot is Tube 1 / Core 1.
        { id: 136, tubeNo: 1, coreNo: 1 },
    ];

    const resolved = resolveContinuationDropFiberIds(
        selectedRows,
        candidateFibers,
    );

    assert.deepEqual(resolved, [101]);
});

test("falls back to id matching when tube/core metadata is missing", () => {
    const candidateFibers = [{ id: 77, tube_no: 2, local_no: 3 }];
    const selectedRows = [{ id: 77 }];

    const resolved = resolveContinuationDropFiberIds(
        selectedRows,
        candidateFibers,
    );

    assert.deepEqual(resolved, [77]);
});

test("deduplicates resolved fiber ids", () => {
    const candidateFibers = [{ id: 55, tube_no: 1, local_no: 1 }];
    const selectedRows = [
        { id: 55, tubeNo: 1, coreNo: 1 },
        { id: 55, tubeNo: 1, coreNo: 1 },
    ];

    const resolved = resolveContinuationDropFiberIds(
        selectedRows,
        candidateFibers,
    );

    assert.deepEqual(resolved, [55]);
});
