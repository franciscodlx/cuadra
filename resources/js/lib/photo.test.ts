import { expect, it } from 'vitest';
import { fitWithin } from './photo';

it('reduce la foto al lado mayor sin deformarla ni agrandarla', () => {
  expect(fitWithin(4032, 3024)).toEqual({ width: 1600, height: 1200 });
  expect(fitWithin(3024, 4032)).toEqual({ width: 1200, height: 1600 });
  expect(fitWithin(800, 600)).toEqual({ width: 800, height: 600 });
});
