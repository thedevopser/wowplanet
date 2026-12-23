// Rows of 44 pixels under the header and the filters of a list, on a phone screen.
export const EAGER_IMAGE_ROWS = 8;

export function imageLoadingAt(index) {
    if (!Number.isInteger(index) || index < 0) {
        throw new RangeError(`A row position is a non-negative integer, got ${index}`);
    }

    return index < EAGER_IMAGE_ROWS ? 'eager' : 'lazy';
}
