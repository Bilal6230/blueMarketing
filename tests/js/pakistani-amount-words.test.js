'use strict';
const assert = require('node:assert/strict');
require('../../public/js/pakistani-amount-words.js');
const words = globalThis.numberToWords;
assert.equal(words.toWords('3000000'), 'Thirty Lakh');
assert.equal(words.toWords('191666.66'), 'One Lakh Ninety One Thousand Six Hundred Sixty Six and Sixty Six Paisa');
assert.equal(words.toWords('0.01'), 'Zero and One Paisa');
assert.equal(words.toWords('999.999'), 'One Thousand');
