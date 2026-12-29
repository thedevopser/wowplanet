const HEADROOM = 1.15;
const MAX_TICKS = 4;
const STEP_FACTORS = Object.freeze([1, 2, 5]);
const MIN_MONTHS_BETWEEN_LABELS = 3;

const fits = (step, max) => Math.floor(max / step) < MAX_TICKS;

function stepFor(max, magnitude = 1) {
    const step = STEP_FACTORS.map((factor) => factor * magnitude).find((candidate) => fits(candidate, max));

    return step ?? stepFor(max, magnitude * 10);
}

/**
 * The top of the vertical axis and its whole graduations, from zero.
 */
export function columnScale(values, goodThreshold) {
    const max = Math.max(goodThreshold, ...values.map((value) => value ?? 0)) * HEADROOM;
    const step = stepFor(max);

    return { max, ticks: Array.from({ length: Math.floor(max / step) + 1 }, (_, index) => index * step) };
}

/**
 * Whether two months, given by their position from the oldest, are too close to carry a label each.
 */
export function areCrowded(positions) {
    const sorted = positions.toSorted((first, second) => first - second);

    return sorted.some((position, index) => index > 0 && position - sorted[index - 1] < MIN_MONTHS_BETWEEN_LABELS);
}

/**
 * Heights measured from the top: the lowest label stays, those above it are lifted until they are a gap apart.
 */
export function spreadLabels(heights, gap) {
    const fromTheBottom = heights.map((height, index) => ({ height, index })).toSorted((first, second) => second.height - first.height);
    const spread = fromTheBottom.reduce((placed, { height, index }) => {
        const ceiling = placed.length === 0 ? height : placed.at(-1).height - gap;

        return [...placed, { height: Math.min(height, ceiling), index }];
    }, []);

    return spread.toSorted((first, second) => first.index - second.index).map(({ height }) => height);
}
