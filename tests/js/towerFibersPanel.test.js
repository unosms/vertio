import test from "node:test";
import assert from "node:assert/strict";
import { normalizeTowerCableFibersPayload } from "../../resources/js/map/services/fibersApi.js";
import { extractIncomingCables } from "../../resources/js/map/ui/towerFibersPanel.js";

test("extractIncomingCables lists only cables incoming to selected tower", () => {
    const tower = {
        id: 22,
        cables: [
            {
                id: 7,
                name: "CBL-007",
                a_type: "TOWER",
                a_id: 10,
                b_type: "TOWER",
                b_id: 22,
                tube_count: 6,
                fiber_count: 36,
            },
            {
                id: 8,
                name: "CBL-008",
                a_type: "TOWER",
                a_id: 22,
                b_type: "TOWER",
                b_id: 30,
                tube_count: 6,
                fiber_count: 36,
            },
            {
                id: 9,
                name: "CBL-009",
                a_type: "SITE",
                a_id: 2,
                b_type: "TOWER",
                b_id: 22,
                tube_count: 4,
                fiber_count: 24,
            },
        ],
    };

    const incoming = extractIncomingCables(tower, {
        resolveAssetLabel: (type, id) => `${type}#${id}`,
    });

    assert.equal(incoming.length, 2);
    assert.equal(incoming[0].id, 7);
    assert.equal(incoming[1].id, 9);
    assert.equal(incoming[0].fromLabel, "TOWER#10");
    assert.equal(incoming[1].fromLabel, "SITE#2");
});

test("extractIncomingCables includes segment-marked incoming cables", () => {
    const tower = {
        id: 22,
        cables: [
            {
                id: 70,
                name: "CBL-070",
                a_type: "TOWER",
                a_id: 22,
                b_type: "TOWER",
                b_id: 40,
                incoming_to_tower: true,
                incoming_from_type: "TOWER",
                incoming_from_id: 10,
                tube_count: 6,
                fiber_count: 36,
            },
        ],
    };

    const incoming = extractIncomingCables(tower, {
        resolveAssetLabel: (type, id) => `${type}#${id}`,
    });

    assert.equal(incoming.length, 1);
    assert.equal(incoming[0].id, 70);
    assert.equal(incoming[0].fromLabel, "TOWER#10");
});

test("normalizeTowerCableFibersPayload returns grouped tubes/cores with normalized status", () => {
    const payload = normalizeTowerCableFibersPayload({
        tower_id: 33,
        cable: {
            id: 105,
            name: "CBL-105",
            fiber_count: 4,
            tube_count: 2,
            from: { type: "TOWER", id: 31, name: "TWR-031" },
        },
        tubes: [
            {
                tubeIndex: 2,
                tubeColor: "Orange",
                cores: [
                    {
                        fiberId: 5004,
                        coreIndex: 2,
                        coreColor: "Orange",
                        status: "unknown-status",
                    },
                    {
                        fiberId: 5003,
                        coreIndex: 1,
                        coreColor: "Blue",
                        status: "SPLICED",
                    },
                ],
            },
            {
                tubeIndex: 1,
                tubeColor: "Blue",
                cores: [
                    {
                        fiberId: 5001,
                        coreIndex: 1,
                        coreColor: "Blue",
                        status: "AVAILABLE",
                    },
                    {
                        fiberId: 5002,
                        coreIndex: 2,
                        coreColor: "Orange",
                        status: "OCCUPIED",
                    },
                ],
            },
        ],
    });

    assert.equal(payload.towerId, 33);
    assert.equal(payload.cable.id, 105);
    assert.equal(payload.tubes.length, 2);
    assert.equal(payload.tubes[0].tubeIndex, 1);
    assert.equal(payload.tubes[1].tubeIndex, 2);
    assert.equal(payload.tubes[1].cores[0].status, "SPLICED");
    assert.equal(payload.tubes[1].cores[1].status, "AVAILABLE");
    assert.equal(payload.fibers.length, 4);
});
