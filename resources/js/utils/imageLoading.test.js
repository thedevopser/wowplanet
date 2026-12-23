import { describe, it, expect } from 'vitest';
import { EAGER_IMAGE_ROWS, imageLoadingAt } from './imageLoading';

describe('imageLoadingAt', () => {
    it('loads at once the images of the rows a phone shows without scrolling', () => {
        expect(imageLoadingAt(0)).toBe('eager');
        expect(imageLoadingAt(EAGER_IMAGE_ROWS - 1)).toBe('eager');
    });

    it('defers the images of the rows below', () => {
        expect(imageLoadingAt(EAGER_IMAGE_ROWS)).toBe('lazy');
    });

    it.each([-1, 1.5, Number.NaN])('refuses a row position that is not one (%s)', (index) => {
        expect(() => imageLoadingAt(index)).toThrow(RangeError);
    });
});
