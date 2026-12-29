import assert from 'node:assert/strict';
import test from 'node:test';
import {
    instagramFeedCanvasSize,
    storyCanvasSize,
} from '../../resources/js/lib/direct-upload.ts';

void test('pads wide landscape images to Instagram 1.91:1 max ratio', () => {
    const result = instagramFeedCanvasSize(1600, 396);
    assert.deepEqual(result, { width: 1600, height: 838, adjusted: true });
    assert.ok(result.width / result.height <= 1.91);
});

void test('pads tall portrait images to Instagram 4:5 min ratio', () => {
    const result = instagramFeedCanvasSize(400, 1000);
    assert.deepEqual(result, { width: 800, height: 1000, adjusted: true });
    assert.ok(result.width / result.height >= 0.8);
});

void test('keeps images already within 4:5 and 1.91:1 unchanged', () => {
    assert.deepEqual(instagramFeedCanvasSize(1080, 1080), {
        width: 1080,
        height: 1080,
        adjusted: false,
    });
    assert.deepEqual(instagramFeedCanvasSize(1080, 1350), {
        width: 1080,
        height: 1350,
        adjusted: false,
    });
    assert.deepEqual(instagramFeedCanvasSize(1200, 630), {
        width: 1200,
        height: 630,
        adjusted: false,
    });
});

void test('pads wide or square images to 9:16 for Story', () => {
    const square = storyCanvasSize(1080, 1080);
    assert.deepEqual(square, { width: 1080, height: 1920, adjusted: true });

    const wide = storyCanvasSize(1600, 396);
    assert.deepEqual(wide, { width: 1600, height: 2844, adjusted: true });
});

void test('pads overly tall images to 9:16 for Story', () => {
    const tall = storyCanvasSize(800, 2000);
    assert.deepEqual(tall, { width: 1125, height: 2000, adjusted: true });
});

void test('keeps images already matching 9:16 unchanged for Story', () => {
    assert.deepEqual(storyCanvasSize(1080, 1920), {
        width: 1080,
        height: 1920,
        adjusted: false,
    });
});
