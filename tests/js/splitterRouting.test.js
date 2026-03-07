import test from "node:test";
import assert from "node:assert/strict";

import { cableMatchesRouteDestination } from "../../resources/js/map/splitterRouting.js";

test("cableMatchesRouteDestination matches direct endpoint cables", () => {
    assert.equal(
        cableMatchesRouteDestination(
            {
                a_type: "TOWER",
                a_id: 10,
                b_type: "TOWER",
                b_id: 20,
            },
            { type: "TOWER", id: 10 },
            "TOWER",
            20,
        ),
        true,
    );
});

test("cableMatchesRouteDestination matches continued cable segments from intermediate assets", () => {
    assert.equal(
        cableMatchesRouteDestination(
            {
                a_type: "TOWER",
                a_id: 1,
                b_type: "TOWER",
                b_id: 3,
                outgoing_to_type: "TOWER",
                outgoing_to_id: 3,
            },
            { type: "TOWER", id: 2 },
            "TOWER",
            3,
        ),
        true,
    );
});

test("cableMatchesRouteDestination ignores non-matching destinations", () => {
    assert.equal(
        cableMatchesRouteDestination(
            {
                a_type: "TOWER",
                a_id: 1,
                b_type: "TOWER",
                b_id: 3,
                outgoing_to_type: "TOWER",
                outgoing_to_id: 3,
            },
            { type: "TOWER", id: 2 },
            "TOWER",
            4,
        ),
        false,
    );
});
