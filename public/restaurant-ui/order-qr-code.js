(() => {
    'use strict';

    // QR Model 2, version 5-L: 37 modules, one block of 108 data and 26 error-correction codewords.
    const size = 37;
    const dataWords = 108;
    const parityWords = 26;

    function appendBits(target, value, width) {
        for (let shift = width - 1; shift >= 0; shift--) target.push((value >>> shift) & 1);
    }

    function dataCodewords(payload) {
        const bytes = new TextEncoder().encode(payload);
        if (bytes.length > 106) throw new RangeError('Order details exceed the QR capacity.');

        const bits = [];
        appendBits(bits, 4, 4); // Byte mode.
        appendBits(bits, bytes.length, 8);
        for (const byte of bytes) appendBits(bits, byte, 8);
        appendBits(bits, 0, Math.min(4, dataWords * 8 - bits.length));
        while (bits.length % 8) bits.push(0);

        const data = [];
        for (let offset = 0; offset < bits.length; offset += 8) {
            let value = 0;
            for (let bit = 0; bit < 8; bit++) value = (value << 1) | bits[offset + bit];
            data.push(value);
        }
        let padding = 0xec;
        while (data.length < dataWords) {
            data.push(padding);
            padding ^= 0xec ^ 0x11;
        }
        return data;
    }

    function multiply(first, second) {
        let product = 0;
        while (second > 0) {
            if (second & 1) product ^= first;
            second >>>= 1;
            first <<= 1;
            if (first & 0x100) first ^= 0x11d;
        }
        return product;
    }

    function parityCodewords(data) {
        let generator = [1];
        let root = 1;
        for (let degree = 0; degree < parityWords; degree++) {
            const expanded = Array(generator.length + 1).fill(0);
            generator.forEach((coefficient, i) => {
                expanded[i] ^= coefficient;
                expanded[i + 1] ^= multiply(coefficient, root);
            });
            generator = expanded;
            root = multiply(root, 2);
        }

        const remainder = [...data, ...Array(parityWords).fill(0)];
        for (let i = 0; i < data.length; i++) {
            const factor = remainder[i];
            for (let j = 0; j < generator.length; j++) remainder[i + j] ^= multiply(generator[j], factor);
        }
        return remainder.slice(data.length);
    }

    function placePatterns(matrix) {
        const set = (x, y, dark) => { matrix[y][x] = dark; };
        for (const [x, y] of [[3, 3], [size - 4, 3], [3, size - 4]]) {
            for (let dy = -4; dy <= 4; dy++) {
                for (let dx = -4; dx <= 4; dx++) {
                    if (x + dx < 0 || x + dx >= size || y + dy < 0 || y + dy >= size) continue;
                    const radius = Math.max(Math.abs(dx), Math.abs(dy));
                    set(x + dx, y + dy, radius !== 2 && radius !== 4);
                }
            }
        }

        for (let i = 8; i < size - 8; i++) {
            set(i, 6, i % 2 === 0);
            set(6, i, i % 2 === 0);
        }
        for (let dy = -2; dy <= 2; dy++) {
            for (let dx = -2; dx <= 2; dx++) {
                set(30 + dx, 30 + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
            }
        }

        const format = 0x77c4; // BCH-protected format bits for error correction L and mask 0.
        const formatBit = bit => Boolean(format & (1 << bit));
        for (let bit = 0; bit <= 5; bit++) set(8, bit, formatBit(bit));
        set(8, 7, formatBit(6));
        set(8, 8, formatBit(7));
        set(7, 8, formatBit(8));
        for (let bit = 9; bit < 15; bit++) set(14 - bit, 8, formatBit(bit));
        for (let bit = 0; bit < 8; bit++) set(size - 1 - bit, 8, formatBit(bit));
        for (let bit = 8; bit < 15; bit++) set(8, size - 15 + bit, formatBit(bit));
        set(8, size - 8, true);
    }

    function matrixFor(payload) {
        const data = dataCodewords(payload);
        const encoded = [...data, ...parityCodewords(data)];
        const matrix = Array.from({ length: size }, () => Array(size).fill(null));
        placePatterns(matrix);

        let index = 0;
        let upward = true;
        for (let right = size - 1; right >= 1; right -= 2) {
            if (right === 6) right = 5; // Skip the vertical timing pattern.
            for (let row = 0; row < size; row++) {
                const y = upward ? size - 1 - row : row;
                for (const x of [right, right - 1]) {
                    if (matrix[y][x] !== null) continue;
                    const byte = encoded[index >>> 3] ?? 0; // Remaining modules carry zero bits.
                    const bit = (byte >>> (7 - (index & 7))) & 1;
                    matrix[y][x] = Boolean(bit ^ ((x + y) % 2 === 0 ? 1 : 0));
                    index++;
                }
            }
            upward = !upward;
        }
        return matrix;
    }

    window.renderRestaurantOrderQr = (canvas, payload) => {
        const matrix = matrixFor(payload);
        const moduleSize = 6;
        const quietZone = 4;
        canvas.width = canvas.height = (size + 2 * quietZone) * moduleSize;
        const context = canvas.getContext('2d');
        if (!context) throw new Error('The QR display is unavailable.');

        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = '#000';
        matrix.forEach((row, y) => row.forEach((dark, x) => {
            if (dark) context.fillRect((x + quietZone) * moduleSize, (y + quietZone) * moduleSize, moduleSize, moduleSize);
        }));
    };
})();
