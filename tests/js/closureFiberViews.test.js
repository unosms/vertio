import test from "node:test";
import assert from "node:assert/strict";
import { buildClosureFiberViewBuckets } from "../../resources/js/map/closureFiberViews.js";

test("classifies closure fibers into spliced, split, and empty views", () => {
    const fibers = [
        { id: 1, tube_no: 1, local_no: 1 },
        { id: 2, tube_no: 1, local_no: 2 },
        { id: 3, tube_no: 1, local_no: 3 },
    ];
    const refsByFiberId = new Map([
        [1, [{ id: 101, otherType: "FIBER", otherId: 91 }]],
        [2, [{ id: 102, otherType: "SPLITTER_PORT", otherId: 801 }]],
        [3, []],
    ]);

    const buckets = buildClosureFiberViewBuckets(fibers, refsByFiberId);

    assert.equal(buckets.counts.spliced, 1);
    assert.equal(buckets.counts.split, 1);
    assert.equal(buckets.counts.empty, 1);
    assert.deepEqual(buckets.byView.spliced.map((row) => row.fiberId), [1]);
    assert.deepEqual(buckets.byView.split.map((row) => row.fiberId), [2]);
    assert.deepEqual(buckets.byView.empty.map((row) => row.fiberId), [3]);
});

test("keeps a fiber visible in both spliced and split views when both links exist", () => {
    const fibers = [{ id: 10, tube_no: 2, local_no: 4 }];
    const refsByFiberId = {
        10: [
            { id: 201, otherType: "FIBER", otherId: 77 },
            { id: 202, otherType: "SPLITTER_PORT", otherId: 901 },
        ],
    };

    const buckets = buildClosureFiberViewBuckets(fibers, refsByFiberId);
    const row = buckets.rowByFiberId.get(10);

    assert.deepEqual(row.views, ["spliced", "split"]);
    assert.equal(buckets.counts.spliced, 1);
    assert.equal(buckets.counts.split, 1);
    assert.equal(buckets.counts.empty, 0);
});

test("deduplicates duplicate connection references by connection id", () => {
    const fibers = [{ id: 25 }];
    const refsByFiberId = {
        25: [
            { id: 301, otherType: "FIBER", otherId: 80 },
            { id: 301, otherType: "FIBER", otherId: 80 },
        ],
    };

    const buckets = buildClosureFiberViewBuckets(fibers, refsByFiberId);
    const row = buckets.rowByFiberId.get(25);

    assert.equal(row.spliceRefs.length, 1);
    assert.equal(row.refs.length, 1);
    assert.equal(buckets.counts.spliced, 1);
});

test("does not classify non-splice/non-split links as empty", () => {
    const fibers = [{ id: 50 }];
    const refsByFiberId = {
        50: [{ id: 401, otherType: "ODF_PORT", otherId: 501 }],
    };

    const buckets = buildClosureFiberViewBuckets(fibers, refsByFiberId);
    const row = buckets.rowByFiberId.get(50);

    assert.deepEqual(row.views, []);
    assert.equal(buckets.counts.spliced, 0);
    assert.equal(buckets.counts.split, 0);
    assert.equal(buckets.counts.empty, 0);
});

