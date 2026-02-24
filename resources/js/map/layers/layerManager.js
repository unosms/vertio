export function setMapLayerVisibility(map, layerId, isVisible) {
    if (!map || !layerId || !map.getLayer(layerId)) {
        return;
    }
    map.setLayoutProperty(layerId, "visibility", isVisible ? "visible" : "none");
}

