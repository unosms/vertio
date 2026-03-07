import test from "node:test";
import assert from "node:assert/strict";

import {
    buildLocalSplitterInputFiberMap,
    classifyContinuationFibers,
} from "../../resources/js/map/services/continuationRules.js";

test("buildLocalSplitterInputFiberMap tracks only local splitter input connections", () => {
    const closures = [
        {
            id: 7,
            name: "Tower Box",
            type: "FCSB",
            splitters: [
                {
                    id: 41,
                    ratio: "1:2",
                    in_port_label: "IN",
                    ports: [
                        { id: 101, port_no: 0 },
                        { id: 102, port_no: 1 },
                    ],
                },
            ],
        },
    ];
    const connections = [
        { a_type: "FIBER", a_id: 501, b_type: "SPLITTER_PORT", b_id: 101 },
        { a_type: "FIBER", a_id: 502, b_type: "SPLITTER_PORT", b_id: 102 },
        { a_type: "FIBER", a_id: 503, b_type: "SPLITTER_PORT", b_id: 999 },
    ];

    const result = buildLocalSplitterInputFiberMap(closures, connections);

    assert.equal(result.size, 1);
    assert.deepEqual(result.get(501), {
        portId: 101,
        closureId: 7,
        closureName: "Tower Box",
        closureType: "FCSB",
        splitterId: 41,
        splitterRatio: "1:2",
        inputLabel: "IN",
    });
    assert.equal(result.has(502), false);
    assert.equal(result.has(503), false);
});

test("classifyContinuationFibers holds local splitter inputs and excludes assigned fibers", () => {
    const cable = {
        id: 88,
        name: "CBL-088",
        fibers: [
            { id: 1, fiber_no: 1, tube_no: 1, color: "blue" },
            { id: 2, fiber_no: 2, tube_no: 1, color: "orange" },
            { id: 3, fiber_no: 3, tube_no: 1, color: "green" },
            { id: 4, fiber_no: 4, tube_no: 1, color: "brown" },
        ],
    };

    const result = classifyContinuationFibers(cable, {
        assignedFiberIds: new Set([2, 3]),
        splitterInputFiberMap: new Map([
            [
                3,
                {
                    portId: 901,
                    closureId: 17,
                    closureName: "BX-017",
                    closureType: "FCSB",
                    splitterId: 77,
                    splitterRatio: "1:4",
                    inputLabel: "IN",
                },
            ],
        ]),
        stableLocalMap: new Map([
            [1, 1],
            [3, 3],
            [4, 4],
        ]),
    });

    assert.deepEqual(
        result.eligibleFibers.map((fiber) => ({
            id: fiber.id,
            local_no: fiber.local_no,
            cable_id: fiber.cable_id,
            cable_name: fiber.cable_name,
        })),
        [
            { id: 1, local_no: 1, cable_id: 88, cable_name: "CBL-088" },
            { id: 4, local_no: 4, cable_id: 88, cable_name: "CBL-088" },
        ],
    );
    assert.deepEqual(
        result.heldLocalFibers.map((fiber) => ({
            id: fiber.id,
            local_no: fiber.local_no,
            hold_context: fiber.hold_context,
        })),
        [
            {
                id: 3,
                local_no: 3,
                hold_context: {
                    portId: 901,
                    closureId: 17,
                    closureName: "BX-017",
                    closureType: "FCSB",
                    splitterId: 77,
                    splitterRatio: "1:4",
                    inputLabel: "IN",
                },
            },
        ],
    );
});

test("classifyContinuationFibers keeps assigned splitter-fed cores visible as held local", () => {
    const result = classifyContinuationFibers(
        {
            id: 90,
            name: "CBL-090",
            fibers: [{ id: 10, fiber_no: 1, tube_no: 1, color: "blue" }],
        },
        {
            assignedFiberIds: new Set([10]),
            splitterInputFiberMap: new Map([
                [10, { portId: 700, closureId: 22, inputLabel: "IN" }],
            ]),
        },
    );

    assert.deepEqual(result.eligibleFibers, []);
    assert.equal(result.heldLocalFibers.length, 1);
    assert.equal(result.heldLocalFibers[0].id, 10);
});
