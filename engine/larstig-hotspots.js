function trailHotspotSvg(tag) {
    return document.createElementNS('http://www.w3.org/2000/svg', tag);
}

function trailHotspotDrawPolygon(target, points) {
    const svg = trailHotspotSvg('svg');
    svg.setAttribute('viewBox', '0 0 1000 1000');
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.setAttribute('aria-hidden', 'true');
    const polygon = trailHotspotSvg('polygon');
    polygon.setAttribute('points', points.map(point => point.join(',')).join(' '));
    svg.append(polygon);
    target.prepend(svg);

    // Center the choice marker inside the polygon even for concave areas.
    const heights = [...new Set(points.map(([,y]) => y))].sort((a,b) => a-b);
    let bestWidth = 0;
    for (let i = 1; i < heights.length; i++) {
        const y = (heights[i-1]+heights[i])/2;
        const crossings = points.flatMap(([x,startY], index) => {
            const [endX,endY] = points[(index+1)%points.length];
            return (startY > y) !== (endY > y) ? [x+(endX-x)*(y-startY)/(endY-startY)] : [];
        }).sort((a,b) => a-b);
        for (let j = 0; j < crossings.length; j += 2) {
            const width = crossings[j+1]-crossings[j];
            if (width <= bestWidth) continue;
            bestWidth = width;
            target.style.setProperty('--hotspot-label-x', (crossings[j]+width/2)/10 + '%');
            target.style.setProperty('--hotspot-label-y', y/10 + '%');
        }
    }
}

function trailHotspotSimplify(points, tolerance) {
    const first = points[0];
    const last = points.at(-1);
    const dx = last[0]-first[0], dy = last[1]-first[1];
    const lengthSquared = dx*dx+dy*dy;
    let farthest = 0, split = 0;
    for (let i = 1; i < points.length-1; i++) {
        const [x,y] = points[i];
        const fraction = lengthSquared ? Math.min(1,Math.max(0,((x-first[0])*dx+(y-first[1])*dy)/lengthSquared)) : 0;
        const distance = Math.hypot(x-first[0]-fraction*dx,y-first[1]-fraction*dy);
        if (distance > farthest) {
            farthest = distance;
            split = i;
        }
    }
    if (farthest <= tolerance) return [first,last];
    return [...trailHotspotSimplify(points.slice(0,split+1),tolerance).slice(0,-1),
        ...trailHotspotSimplify(points.slice(split),tolerance)];
}

function trailHotspotSimpleContour(points) {
    if (new Set(points.map(point => point.join())).size !== points.length) return false;
    const side = ([ax,ay],[bx,by],[x,y]) => Math.sign((bx-ax)*(y-ay)-(by-ay)*(x-ax));
    const within = ([ax,ay],[bx,by],[x,y]) => x >= Math.min(ax,bx) && x <= Math.max(ax,bx) &&
        y >= Math.min(ay,by) && y <= Math.max(ay,by);
    for (let i = 0; i < points.length; i++) {
        const a = points[i], b = points[(i+1)%points.length];
        for (let j = i+2; j < points.length; j++) {
            if (i === 0 && j === points.length-1) continue;
            const c = points[j], d = points[(j+1)%points.length];
            const abc = side(a,b,c), abd = side(a,b,d), cda = side(c,d,a), cdb = side(c,d,b);
            if ((abc*abd < 0 && cda*cdb < 0) || (!abc && within(a,b,c)) || (!abd && within(a,b,d)) ||
                (!cda && within(c,d,a)) || (!cdb && within(c,d,b))) return false;
        }
    }
    return true;
}

function trailHotspotFreeform(id, samples) {
    if (samples.length < 3) return null;
    let tolerance = 3;
    let points = trailHotspotSimplify(samples,tolerance);
    while (points.length > 64) points = trailHotspotSimplify(samples,tolerance *= 1.5);
    if (points.length > 1 && points[0].join() === points.at(-1).join()) points.pop();
    return trailHotspotPolygon(id, points);
}

function trailHotspotPolygon(id, points) {
    if (points.length < 3 || points.length > 64) return null;
    const xs = points.map(([x]) => x);
    const ys = points.map(([,y]) => y);
    const x = Math.min(...xs), y = Math.min(...ys);
    const width = Math.max(...xs)-x, height = Math.max(...ys)-y;
    const signedArea = points.reduce((sum,[px,py],index) => {
        const [nextX,nextY] = points[(index+1)%points.length];
        return sum + px*nextY-py*nextX;
    },0);
    if (width < 15 || height < 15 || Math.abs(signedArea) < 225) return null;
    const localPoints = points.map(([px,py]) => [Math.round((px-x)*1000/width),Math.round((py-y)*1000/height)]);
    if (!trailHotspotSimpleContour(localPoints)) return null;
    return {id,shape:'polygon',x,y,width,height,points:localPoints};
}
