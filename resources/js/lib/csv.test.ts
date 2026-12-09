import { describe, expect, it } from 'vitest';
import { decodeCsv } from './csv';

const bytes = (values: number[]) => new Uint8Array(values).buffer;

describe('decodeCsv', () => {
  it('UTF-8 con BOM pierde el BOM', () => {
    expect(decodeCsv(bytes([0xef, 0xbb, 0xbf, 0x46, 0x2c, 0xc3, 0xb1]))).toBe('F,ñ');
  });

  it('Windows-1252 (Excel) se lee con sus acentos', () => {
    // «Panadería» con í = 0xED en Windows-1252: no es UTF-8 válido.
    expect(decodeCsv(bytes([0x50, 0x61, 0x6e, 0x61, 0x64, 0x65, 0x72, 0xed, 0x61]))).toBe('Panadería');
  });
});
