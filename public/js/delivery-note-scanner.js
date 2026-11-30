/**
 * Greek Delivery Note (Δελτίο Αποστολής) Camera / Image OCR Scanner v2
 * - CV Pipeline: Auto-deskew, integral-image shadow normalization, paper-grain suppression & soft sharpen
 * - Optional interactive crop box to isolate only the items table
 * - Tesseract.js v5 (ell + eng, tessdata_best, PSM 6) with bounding-box row reconstruction
 * - Code-Anchored Multi-Line Parser: detects product codes on the left, merges 2+ line descriptions,
 *   and strictly isolates table start/end bounds to eliminate header/footer false positives.
 */
(function (global) {
    'use strict';

    const TESSERACT_CDN = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
    const TESSDATA_BEST = 'https://tessdata.projectnaptha.com/4.0.0_best';

    const UNIT_ALIASES = {
        'τεμ': 'τεμ', 'τεμ.': 'τεμ', 'τμχ': 'τεμ', 'τμχ.': 'τεμ', 'τεμαχιο': 'τεμ', 'τεμάχιο': 'τεμ',
        'τεμαχια': 'τεμ', 'τεμάχια': 'τεμ', 'tem': 'τεμ', 'tem.': 'τεμ', 'tmx': 'τεμ', 'pcs': 'τεμ', 'pc': 'τεμ',
        'μ': 'μ', 'μ.': 'μ', 'μετρο': 'μ', 'μέτρο': 'μ', 'μετρα': 'μ', 'μέτρα': 'μ', 'μετ': 'μ', 'μετ.': 'μ',
        'm': 'μ', 'mtr': 'μ', 'met': 'μ', 'meters': 'μ',
        'μ²': 'μ²', 'τμ': 'μ²', 'τ.μ': 'μ²', 'τ.μ.': 'μ²', 'm2': 'μ²', 'm²': 'μ²',
        'μ³': 'μ³', 'κμ': 'μ³', 'κ.μ': 'μ³', 'κ.μ.': 'μ³', 'm3': 'μ³', 'm³': 'μ³',
        'κιλα': 'κιλά', 'κιλά': 'κιλά', 'κιλο': 'κιλά', 'κιλό': 'κιλά', 'κιλ': 'κιλά', 'kg': 'κιλά', 'kgr': 'κιλά',
        'γρ': 'γρ', 'γρ.': 'γρ', 'gr': 'γρ', 'g': 'γρ',
        'τονοι': 'τόνοι', 'τόνοι': 'τόνοι', 'τονος': 'τόνοι', 'τόνος': 'τόνοι', 'ton': 'τόνοι', 'tn': 'τόνοι',
        'λιτρα': 'λίτρα', 'λίτρα': 'λίτρα', 'λιτ': 'λίτρα', 'λίτρο': 'λίτρα', 'lt': 'λίτρα', 'l': 'λίτρα', 'ltr': 'λίτρα',
        'ml': 'ml',
        'σετ': 'σετ', 'set': 'σετ', 'ζευγ': 'σετ', 'ζευγος': 'σετ', 'ζευγάρι': 'σετ',
        'κουτι': 'κουτί', 'κουτί': 'κουτί', 'κουτια': 'κουτί', 'κουτιά': 'κουτί', 'κτ': 'κουτί', 'κτ.': 'κουτί', 'box': 'κουτί',
        'σακι': 'σακί', 'σακί': 'σακί', 'σακια': 'σακί', 'σακιά': 'σακί', 'bag': 'σακί',
        'παλετα': 'παλέτα', 'παλέτα': 'παλέτα', 'παλ': 'παλέτα', 'pal': 'παλέτα',
        'ρολο': 'ρολό', 'ρολό': 'ρολό', 'ρολα': 'ρολό', 'ρολά': 'ρολό', 'ρολ': 'ρολό', 'roll': 'ρολό',
        'φυλλο': 'φύλλο', 'φύλλο': 'φύλλο', 'φυλλα': 'φύλλο', 'φύλλα': 'φύλλο',
        'κιβωτιο': 'κιβώτιο', 'κιβώτιο': 'κιβώτιο', 'κιβ': 'κιβώτιο', 'κιβ.': 'κιβώτιο', 'ctn': 'κιβώτιο',
        'ωρες': 'ώρες', 'ώρες': 'ώρες', 'ωρα': 'ώρες', 'ώρα': 'ώρες', 'hr': 'ώρες', 'hrs': 'ώρες',
        'ημερες': 'ημέρες', 'ημέρες': 'ημέρες', 'ημερα': 'ημέρες', 'ημέρα': 'ημέρες',
    };

    const LATIN_TO_GREEK = {
        'A': 'Α', 'B': 'Β', 'E': 'Ε', 'Z': 'Ζ', 'H': 'Η', 'I': 'Ι', 'K': 'Κ',
        'M': 'Μ', 'N': 'Ν', 'O': 'Ο', 'P': 'Ρ', 'T': 'Τ', 'X': 'Χ', 'Y': 'Υ',
        'a': 'α', 'e': 'ε', 'i': 'ι', 'o': 'ο', 'p': 'ρ', 'k': 'κ', 'v': 'ν', 'x': 'χ', 'y': 'υ'
    };

    const HEADER_KEYWORDS = [
        'περιγραφ', 'ειδος', 'ειδη', 'ποσοτ', 'μοναδ', 'μ.μ', 'μμ', 'κωδικ', 'αξια', 'τιμη', 'εκπτ'
    ];

    const FOOTER_STOP_KEYWORDS = [
        'συνολο', 'υποσυνολο', 'καθαρη αξια', 'αξια προ εκπτ', 'πληρωτεο', 'προηγουμενο υπολοιπο',
        'νεο υπολοιπο', 'μεταφορα σε', 'συνολικη ποσοτ', 'συνολο ποσοτ', 'παρατηρησ',
        'ο παραδους', 'ο παραλαβων', 'υπογραφ', 'μαρκ', 'ααδε', 'mydata', 'qr code',
        'τροπος μεταφορ', 'ειδος συσκευασ'
    ];

    const METADATA_NOISE_KEYWORDS = [
        'αφμ', 'α.φ.μ', 'δου', 'δ.ο.υ', 'γεμη', 'γ.ε.μ.η', 'iban', 'swift', 'bic',
        'τηλ', 'τηλεφ', 'φαξ', 'fax', 'email', 'e-mail', 'www.', 'http',
        'σκοπος διακινησ', 'τοπος φορτωσ', 'τοπος προορισμ', 'διευθυνση', 'οδος', 'λεωφ',
        'παραληπτ', 'εκδοτ', 'πελατ', 'πινακιδ', 'αυτοκινητ', 'οδηγος',
        'ημερομην', 'ωρα εκδοσ', 'σειρα', 'αρ. παραστ', 'αριθμος παραστ', 'σελιδα',
        'δελτιο αποστολ', 'τιμολογιο', 'παροχη υπηρεσ', 'αποδειξη', 'μετρητοις', 'επι πιστωσ',
        'τραπεζ', 'eurobank', 'alpha bank', 'πειραιως', 'εθνικη'
    ];

    function stripAccents(str) {
        return String(str || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function repairGreekToken(token) {
        if (!token) return token;
        if (/^\d+[xχ\*]\d+/i.test(token)) return token;
        if (/^[A-Za-z0-9\-\/\.]+$/.test(token)) return token;

        const greekMatches = token.match(/[\u0370-\u03FF\u1F00-\u1FFF]/g) || [];
        const latinMatches = token.match(/[A-Za-z]/g) || [];
        if (greekMatches.length >= 2 && latinMatches.length > 0 && latinMatches.length <= greekMatches.length) {
            return token.replace(/[ABEZHIKMNOPTXYaeiopkvyx]/g, ch => LATIN_TO_GREEK[ch] || ch);
        }
        return token;
    }

    function repairGreekOcrLine(line) {
        let s = String(line || '').replace(/[|~`^_]+/g, ' ').trim();
        s = s.replace(/(^|\s)([\u0391-\u03A9A-Z](?: [\u0391-\u03A9A-Z]){3,})(?=\s|$)/g, (_, lead, seq) => {
            return lead + seq.replace(/ /g, '');
        });
        s = s.replace(/\s+/g, ' ').trim();
        return s.split(' ').map(repairGreekToken).join(' ').trim();
    }

    function normalizeUnit(token) {
        if (!token) return null;
        const clean = stripAccents(token).replace(/[.,;:()]/g, '').trim();
        if (UNIT_ALIASES[clean]) return UNIT_ALIASES[clean];
        if (/^(tem|t3m|τεπ|τ3μ)$/i.test(clean)) return 'τεμ';
        return null;
    }

    function parseGreekNumber(str) {
        if (!str) return null;
        const trimmed = String(str).trim();
        // Guard against OCR separating trailing decimals with whitespace (e.g. "300 00" instead of "300,00")
        const spacedZero = trimmed.match(/^(\d+)\s+(0{1,3})$/);
        if (spacedZero) {
            const val = parseFloat(spacedZero[1]);
            return Number.isFinite(val) && val > 0 ? val : null;
        }
        let s = trimmed.replace(/\s+/g, '');
        if (!/^\d+(?:[.,]\d{1,3})*$/.test(s)) return null;

        if (s.includes(',') && s.includes('.')) {
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (s.includes(',')) {
            const parts = s.split(',');
            if (parts.length === 2 && parts[1].length <= 3) {
                s = parts[0] + '.' + parts[1];
            } else {
                s = s.replace(/,/g, '');
            }
        }
        const num = parseFloat(s);
        return Number.isFinite(num) && num > 0 ? num : null;
    }

    function isProtectedSpecToken(tok) {
        return /^\d+[xχ\*]\d+/i.test(tok) ||
            /^\d+(?:[.,]\d+)?\s*(?:mm|cm|kw|kva|kvar|kv|ka|w|v|a|ma|ah|hz|mhz|mah|bar|ohm|ip\d*|gb|mb)$/i.test(tok) ||
            /^[Φφ]\d+/i.test(tok) ||
            /^ip\d{2}$/i.test(tok);
    }

    function isMoneyOrTaxToken(tok) {
        return /%$/.test(tok) || /[€$£]/.test(tok) || /^eur$/i.test(tok);
    }

    /**
     * Detect whether the leading token(s) of a row represent a supplier Product Code (or line # + Product Code).
     * e.g.: "010245", "EL-204", "300.12", "AB1234", "1. 010245", "5201234567890"
     */
    function extractLeadingProductCode(tokens) {
        if (!tokens || tokens.length < 2) return null;
        let idx = 0;
        let consumed = 0;

        // Optional small line index at very start: "1", "1.", "01", "1)"
        const firstClean = tokens[0].replace(/[.)]+$/, '');
        if (/^\d{1,2}$/.test(firstClean) && tokens.length >= 3) {
            idx = 1;
            consumed = 1;
        }

        const cand = tokens[idx] ? tokens[idx].replace(/[.,:;]+$/, '') : '';
        if (cand === '' || isProtectedSpecToken(cand) || isMoneyOrTaxToken(cand) || normalizeUnit(cand)) {
            return null;
        }

        // Reject common years (2020..2035) or dates or comma decimals (e.g. 12,50)
        if (/^20[23]\d$/.test(cand) || /^\d{1,2}\/\d{1,2}\/\d{2,4}$/.test(cand) || /^\d+,\d{1,2}$/.test(cand)) {
            return null;
        }

        const isNumericSku = /^\d{3,14}$/.test(cand);
        const isDottedSku = /^\d{2,5}\.\d{2,5}(?:\.\d{1,5})*$/.test(cand);
        const isAlphaNumSku = /^[A-Za-z0-9\u0391-\u03A9\-\.\/]{3,20}$/.test(cand) &&
            /\d/.test(cand) &&
            /[A-Za-z\u0391-\u03A9\-\.\/]/.test(cand);

        if ((isNumericSku || isDottedSku || isAlphaNumSku) && idx + 1 < tokens.length) {
            const restText = tokens.slice(idx + 1).join(' ');
            if (/[A-Za-z\u0370-\u03FF]{2,}/.test(restText)) {
                return { code: cand, skipCount: idx + 1 };
            }
        }

        if (consumed === 1 && /^\d{1,2}[.)]$/.test(tokens[0])) {
            return { code: firstClean, skipCount: 1 };
        }

        return null;
    }

    function reconstructVisualRows(ocrData) {
        const words = (ocrData && Array.isArray(ocrData.words)) ? ocrData.words : [];
        if (words.length === 0) {
            return String((ocrData && ocrData.text) || '')
                .split(/\r?\n/)
                .map(t => ({ text: t, segments: [t], x0: 0 }));
        }

        const validWords = words
            .filter(w => w && w.text && w.text.trim() !== '' && w.bbox)
            .map(w => {
                const h = Math.max(8, (w.bbox.y1 || 0) - (w.bbox.y0 || 0));
                const cy = ((w.bbox.y0 || 0) + (w.bbox.y1 || 0)) / 2;
                return {
                    text: w.text.trim(),
                    x0: w.bbox.x0 || 0,
                    x1: w.bbox.x1 || 0,
                    h,
                    cy,
                };
            });

        if (validWords.length === 0) return [];

        const heights = validWords.map(w => w.h).sort((a, b) => a - b);
        const medianH = heights[Math.floor(heights.length / 2)] || 18;
        const yTol = Math.max(7, medianH * 0.52);

        validWords.sort((a, b) => a.cy - b.cy || a.x0 - b.x0);

        const rows = [];
        for (const w of validWords) {
            let targetRow = null;
            let bestDist = Infinity;
            for (const r of rows) {
                const d = Math.abs(w.cy - r.cy);
                if (d <= yTol && d < bestDist) {
                    bestDist = d;
                    targetRow = r;
                }
            }
            if (!targetRow) {
                targetRow = { cy: w.cy, words: [w] };
                rows.push(targetRow);
            } else {
                targetRow.words.push(w);
                targetRow.cy = targetRow.words.reduce((acc, item) => acc + item.cy, 0) / targetRow.words.length;
            }
        }

        rows.sort((a, b) => a.cy - b.cy);

        return rows.map(r => {
            r.words.sort((a, b) => a.x0 - b.x0);
            const segments = [];
            let curSeg = [r.words[0].text];
            const colGap = Math.max(20, medianH * 1.4);
            for (let i = 1; i < r.words.length; i++) {
                const gap = r.words[i].x0 - r.words[i - 1].x1;
                if (gap > colGap) {
                    segments.push(curSeg.join(' '));
                    curSeg = [r.words[i].text];
                } else {
                    curSeg.push(r.words[i].text);
                }
            }
            segments.push(curSeg.join(' '));
            return {
                text: segments.join(' '),
                segments,
                x0: r.words[0].x0
            };
        });
    }

    function containsKeywordToken(normLine, kw) {
        const esc = kw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        // For short keywords (<= 4 chars like "δου", "αφμ", "τηλ", "μμ"), require token boundaries so we don't match inside words like "μοδουλο"
        if (kw.length <= 4) {
            return new RegExp('(?:^|[\\s.,;:/()-])' + esc + '(?=$|[\\s.,;:/()-])').test(normLine);
        }
        return normLine.includes(kw);
    }

    function isHeaderRow(normLine) {
        let hits = 0;
        for (const kw of HEADER_KEYWORDS) {
            if (containsKeywordToken(normLine, kw)) hits++;
        }
        return hits >= 2;
    }

    function isFooterStopRow(normLine) {
        for (const kw of FOOTER_STOP_KEYWORDS) {
            if (containsKeywordToken(normLine, kw)) return true;
        }
        return false;
    }

    function isMetadataNoise(normLine) {
        if (!normLine || normLine.length < 3) return true;
        const letters = normLine.match(/[a-z\u03b1-\u03c9]/g) || [];
        if (letters.length < 2) return true;
        for (const stop of METADATA_NOISE_KEYWORDS) {
            if (containsKeywordToken(normLine, stop)) return true;
        }
        if (/^\s*\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{2,4}\s*$/.test(normLine)) return true;
        // Pure garbage OCR line (mostly symbols or 1-char fragments)
        const words = normLine.split(/\s+/).filter(Boolean);
        const meaningfulWords = words.filter(w => (w.match(/[a-z\u03b1-\u03c9]/g) || []).length >= 2);
        if (meaningfulWords.length === 0) return true;
        return false;
    }

    /**
     * Extract trailing Unit + Quantity + clean Name from a row (given tokens after any leading code).
     */
    function analyzeRowColumns(tokens, segments) {
        let working = tokens.slice();
        while (working.length > 1 && isMoneyOrTaxToken(working[working.length - 1])) {
            working.pop();
        }

        let detectedUnit = null;
        let unitTokenIdx = -1;
        let numericTail = [];
        let cutIndex = working.length;

        for (let idx = working.length - 1; idx >= 1; idx--) {
            const tok = working[idx];
            if (isProtectedSpecToken(tok)) break;
            const u = normalizeUnit(tok);
            if (u) {
                if (!detectedUnit) {
                    detectedUnit = u;
                    unitTokenIdx = idx;
                }
                cutIndex = idx;
                continue;
            }
            const cleanNumTok = tok.replace(/[()]/g, '');
            const numVal = parseGreekNumber(cleanNumTok);
            if (numVal !== null) {
                numericTail.unshift({ index: idx, value: numVal, raw: cleanNumTok });
                cutIndex = idx;
                continue;
            }
            if (/^[\-\|\/]+$/.test(tok)) {
                cutIndex = idx;
                continue;
            }
            break;
        }

        if (cutIndex >= 2 && !detectedUnit) {
            const maybeUnit = normalizeUnit(working[cutIndex - 1]);
            if (maybeUnit) {
                detectedUnit = maybeUnit;
                unitTokenIdx = cutIndex - 1;
                cutIndex -= 1;
            }
        }

        let quantity = null;
        if (numericTail.length >= 1) {
            if (unitTokenIdx >= 0) {
                const beforeUnit = numericTail.filter(n => n.index < unitTokenIdx);
                const afterUnit = numericTail.filter(n => n.index > unitTokenIdx);
                if (beforeUnit.length > 0) {
                    const qtyEntry = beforeUnit[beforeUnit.length - 1];
                    quantity = qtyEntry.value;
                    if (qtyEntry.index > cutIndex) cutIndex = qtyEntry.index;
                } else if (afterUnit.length > 0) {
                    quantity = afterUnit[0].value;
                }
            } else {
                quantity = numericTail[0].value;
                if (quantity > 50000 && numericTail.length > 1) {
                    quantity = numericTail[1].value;
                }
            }
        } else if (Array.isArray(segments) && segments.length >= 2) {
            const tailSeg = segments[segments.length - 1];
            const segNum = parseGreekNumber(tailSeg);
            if (segNum !== null && segNum < 100000) {
                quantity = segNum;
            }
        }

        const nameTokens = working.slice(0, cutIndex);
        const name = nameTokens.join(' ').replace(/^[\s\-–•.:]+|[\s\-–•.:]+$/g, '').trim();
        return {
            name,
            quantity,
            unit: detectedUnit,
            hasQtyOrUnit: quantity !== null || detectedUnit !== null,
            hasPriceColumns: numericTail.length >= 2
        };
    }

    /**
     * Parse reconstructed OCR rows using:
     * 1) Strict Table Start/Stop isolation (Header -> Footer)
     * 2) Code-Anchored Multi-Line Item Grouping (next product code starts next product; wrapped lines merge!)
     */
    function parseGreekDeliveryNote(ocrData) {
        const rawRows = reconstructVisualRows(ocrData);
        const rows = rawRows.map(r => ({
            text: repairGreekOcrLine(r.text),
            segments: r.segments.map(repairGreekOcrLine).filter(Boolean),
            x0: r.x0 || 0
        })).filter(r => r.text.length > 0);

        if (rows.length === 0) return [];

        // 1. Locate Table Header & Footer bounds
        let tableStartIdx = -1;
        for (let i = 0; i < rows.length; i++) {
            if (isHeaderRow(stripAccents(rows[i].text))) {
                tableStartIdx = i + 1;
                break;
            }
        }

        let startIdx = tableStartIdx >= 0 ? tableStartIdx : 0;
        let endIdx = rows.length;
        for (let i = startIdx; i < rows.length; i++) {
            const norm = stripAccents(rows[i].text);
            if (isFooterStopRow(norm)) {
                endIdx = i;
                break;
            }
        }

        const tableRows = rows.slice(startIdx, endIdx).filter(r => {
            const norm = stripAccents(r.text);
            return !isHeaderRow(norm) && !isMetadataNoise(norm) && !isFooterStopRow(norm);
        });

        // 2. Analyze each row for leading Product Code & columns
        const analyzed = tableRows.map(r => {
            const tokens = r.text.split(/\s+/).filter(Boolean);
            const codeInfo = extractLeadingProductCode(tokens);
            const bodyTokens = codeInfo ? tokens.slice(codeInfo.skipCount) : tokens;
            const cols = analyzeRowColumns(bodyTokens, r.segments);
            return {
                rawText: r.text,
                x0: r.x0,
                codeInfo,
                cols
            };
        });

        const codeAnchoredCount = analyzed.filter(a => a.codeInfo !== null).length;
        const useStrictCodeMode = codeAnchoredCount >= 2;

        const items = [];
        let currentItem = null;
        let continuationLines = 0;

        for (let i = 0; i < analyzed.length; i++) {
            const row = analyzed[i];
            const nameLetters = (row.cols.name.match(/[A-Za-z\u0370-\u03FF]/g) || []).length;

            if (useStrictCodeMode) {
                if (row.codeInfo) {
                    // Product code detected -> ALWAYS starts a new product!
                    if (currentItem) items.push(currentItem);
                    if (nameLetters >= 2) {
                        currentItem = {
                            product_code: row.codeInfo.code || '',
                            name: row.cols.name,
                            quantity: row.cols.quantity !== null ? Number(row.cols.quantity.toFixed(2)) : 1,
                            unit: row.cols.unit || 'τεμ',
                            unit_price: 1.00,
                            catalog_material_id: null,
                            _hasExplicitQty: row.cols.quantity !== null
                        };
                        continuationLines = 0;
                    } else {
                        currentItem = null;
                    }
                } else if (currentItem && continuationLines < 3) {
                    // No product code on this row:
                    // Could be wrapped description line 2 (or line 3) of currentItem!
                    // Guard: ignore garbage lines that are mostly random digits/punctuation
                    if (nameLetters >= 3 && row.cols.name.length <= 100) {
                        currentItem.name = (currentItem.name + ' ' + row.cols.name).trim();
                        continuationLines++;
                        if (!currentItem._hasExplicitQty && row.cols.quantity !== null) {
                            currentItem.quantity = Number(row.cols.quantity.toFixed(2));
                            currentItem._hasExplicitQty = true;
                        }
                        if (currentItem.unit === 'τεμ' && row.cols.unit) {
                            currentItem.unit = row.cols.unit;
                        }
                    }
                }
                // Any rows before the very first product code are skipped automatically (eliminates header leakage!)
            } else {
                // Non-coded slip fallback: require explicit qty/unit/price to start a new item;
                // plain descriptive lines merge into the previous item (up to 2 lines).
                if (row.cols.hasQtyOrUnit && nameLetters >= 2) {
                    if (currentItem) items.push(currentItem);
                    currentItem = {
                        name: row.cols.name,
                        quantity: row.cols.quantity !== null ? Number(row.cols.quantity.toFixed(2)) : 1,
                        unit: row.cols.unit || 'τεμ',
                        unit_price: 1.00,
                        catalog_material_id: null,
                        _hasExplicitQty: row.cols.quantity !== null
                    };
                    continuationLines = 0;
                } else if (currentItem && continuationLines < 2 && nameLetters >= 3 && row.cols.name.length <= 90) {
                    currentItem.name = (currentItem.name + ' ' + row.cols.name).trim();
                    continuationLines++;
                }
            }
        }

        if (currentItem) items.push(currentItem);

        // Strip internal flag before returning
        return items
            .map(({ _hasExplicitQty, ...rest }) => rest)
            .filter(it => it.name && (it.name.match(/[A-Za-z\u0370-\u03FF]/g) || []).length >= 2);
    }

    function parseSingleItemRow(lineText, segments) {
        const tokens = String(lineText || '').trim().split(/\s+/).filter(Boolean);
        const codeInfo = extractLeadingProductCode(tokens);
        const bodyTokens = codeInfo ? tokens.slice(codeInfo.skipCount) : tokens;
        const cols = analyzeRowColumns(bodyTokens, segments);
        if (!cols.name || (cols.name.match(/[A-Za-z\u0370-\u03FF]/g) || []).length < 2) return null;
        return {
            name: cols.name,
            quantity: cols.quantity !== null ? Number(cols.quantity.toFixed(2)) : 1,
            unit: cols.unit || 'τεμ',
            unit_price: 1.00,
            catalog_material_id: null
        };
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            repairGreekOcrLine,
            parseGreekDeliveryNote,
            parseSingleItemRow,
            normalizeUnit,
            parseGreekNumber,
            extractLeadingProductCode
        };
    }

    if (typeof global.document === 'undefined') {
        return;
    }

    // =========================================================================
    // BROWSER CV IMAGE PREPROCESSING, AUTO-DESKEW, CROP & MODAL CONTROLLER
    // =========================================================================
    let tesseractLoadPromise = null;
    let tesseractWorker = null;
    let activeStream = null;
    let currentImageEl = null;
    let currentRawFile = null;
    let currentRotation = 0;
    let currentCropRect = null; // normalized { x, y, w, h } in rotated image space (0..1)
    let currentConfig = null;
    let currentItems = [];

    function loadTesseractScript() {
        if (global.Tesseract) return Promise.resolve(global.Tesseract);
        if (tesseractLoadPromise) return tesseractLoadPromise;

        tesseractLoadPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = TESSERACT_CDN;
            script.async = true;
            script.onload = () => resolve(global.Tesseract);
            script.onerror = () => reject(new Error('Αποτυχία φόρτωσης της βιβλιοθήκης OCR (Tesseract.js).'));
            document.head.appendChild(script);
        });
        return tesseractLoadPromise;
    }

    async function getOcrWorker(onProgress) {
        const Tesseract = await loadTesseractScript();
        if (tesseractWorker) return tesseractWorker;

        const logger = m => {
            if (typeof onProgress === 'function' && m && m.status) {
                const pct = typeof m.progress === 'number' ? Math.round(m.progress * 100) : 0;
                onProgress(m.status, pct);
            }
        };

        try {
            tesseractWorker = await Tesseract.createWorker('ell+eng', 1, {
                langPath: TESSDATA_BEST,
                logger
            });
        } catch (err) {
            tesseractWorker = await Tesseract.createWorker('ell+eng', 1, { logger });
        }

        await tesseractWorker.setParameters({
            tessedit_pageseg_mode: '6',
            preserve_interword_spaces: '1',
            user_defined_dpi: '300'
        });

        return tesseractWorker;
    }

    /**
     * Render rotated (and optionally cropped) image onto a canvas, then estimate small skew angle (-4..+4 deg)
     * via horizontal projection profile variance and straighten.
     */
    function buildDeskewedCanvas(img, rotationDeg, cropRect) {
        const rot = ((rotationDeg % 360) + 360) % 360;
        const swap = (rot === 90 || rot === 270);
        const natW = img.naturalWidth || img.width;
        const natH = img.naturalHeight || img.height;
        const rotW = swap ? natH : natW;
        const rotH = swap ? natW : natH;

        const fullCanvas = document.createElement('canvas');
        fullCanvas.width = rotW;
        fullCanvas.height = rotH;
        const fctx = fullCanvas.getContext('2d');
        fctx.save();
        fctx.translate(rotW / 2, rotH / 2);
        fctx.rotate((rot * Math.PI) / 180);
        fctx.drawImage(img, -natW / 2, -natH / 2, natW, natH);
        fctx.restore();

        const sx = cropRect ? Math.max(0, Math.round(cropRect.x * rotW)) : 0;
        const sy = cropRect ? Math.max(0, Math.round(cropRect.y * rotH)) : 0;
        const sw = cropRect ? Math.max(20, Math.round(cropRect.w * rotW)) : rotW;
        const sh = cropRect ? Math.max(20, Math.round(cropRect.h * rotH)) : rotH;

        const maxDim = 2300;
        const minDim = 1600;
        const longest = Math.max(sw, sh);
        let scale = 1;
        if (longest > maxDim) scale = maxDim / longest;
        else if (longest < minDim) scale = Math.min(2.4, minDim / longest);

        const w = Math.max(1, Math.round(sw * scale));
        const h = Math.max(1, Math.round(sh * scale));

        const workCanvas = document.createElement('canvas');
        workCanvas.width = w;
        workCanvas.height = h;
        const wctx = workCanvas.getContext('2d', { willReadFrequently: true });
        wctx.drawImage(fullCanvas, sx, sy, sw, sh, 0, 0, w, h);

        // Quick skew detection on downscaled 320px canvas
        const probeW = 320;
        const probeH = Math.max(80, Math.round((h / w) * probeW));
        const pCanvas = document.createElement('canvas');
        pCanvas.width = probeW;
        pCanvas.height = probeH;
        const pctx = pCanvas.getContext('2d', { willReadFrequently: true });
        pctx.drawImage(workCanvas, 0, 0, probeW, probeH);
        const pd = pctx.getImageData(0, 0, probeW, probeH).data;

        const pGray = new Uint8Array(probeW * probeH);
        for (let i = 0, p = 0; i < pGray.length; i++, p += 4) {
            pGray[i] = (0.299 * pd[p] + 0.587 * pd[p + 1] + 0.114 * pd[p + 2]) < 150 ? 1 : 0;
        }

        let bestAngle = 0;
        let bestVar = -1;
        for (let deg = -3.5; deg <= 3.5; deg += 0.5) {
            const rad = (deg * Math.PI) / 180;
            const sinA = Math.sin(rad);
            const rowSums = new Float32Array(probeH);
            for (let y = 0; y < probeH; y += 2) {
                for (let x = 0; x < probeW; x += 2) {
                    if (pGray[y * probeW + x]) {
                        const ny = Math.round(y - (x - probeW / 2) * sinA);
                        if (ny >= 0 && ny < probeH) rowSums[ny]++;
                    }
                }
            }
            let sumSq = 0;
            for (let y = 0; y < probeH; y++) sumSq += rowSums[y] * rowSums[y];
            if (sumSq > bestVar) {
                bestVar = sumSq;
                bestAngle = deg;
            }
        }

        if (Math.abs(bestAngle) >= 0.5) {
            const deskewed = document.createElement('canvas');
            deskewed.width = w;
            deskewed.height = h;
            const dctx = deskewed.getContext('2d', { willReadFrequently: true });
            dctx.fillStyle = '#ffffff';
            dctx.fillRect(0, 0, w, h);
            dctx.translate(w / 2, h / 2);
            dctx.rotate((-bestAngle * Math.PI) / 180);
            dctx.drawImage(workCanvas, -w / 2, -h / 2);
            return deskewed;
        }

        return workCanvas;
    }

    function preprocessImageForOcr(img, rotationDeg, binarize, cropRect) {
        const canvas = buildDeskewedCanvas(img, rotationDeg, cropRect);
        const w = canvas.width;
        const h = canvas.height;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });

        const imgData = ctx.getImageData(0, 0, w, h);
        const d = imgData.data;
        const n = w * h;
        const gray = new Float32Array(n);

        for (let i = 0, p = 0; i < n; i++, p += 4) {
            gray[i] = 0.299 * d[p] + 0.587 * d[p + 1] + 0.114 * d[p + 2];
        }

        const w1 = w + 1;
        const integral = new Float64Array(w1 * (h + 1));
        for (let y = 1; y <= h; y++) {
            let rowSum = 0;
            const srcOff = (y - 1) * w;
            const curOff = y * w1;
            const prevOff = (y - 1) * w1;
            for (let x = 1; x <= w; x++) {
                rowSum += gray[srcOff + x - 1];
                integral[curOff + x] = integral[prevOff + x] + rowSum;
            }
        }

        const r = Math.max(20, Math.round(Math.min(w, h) * 0.025));
        const norm = new Uint8ClampedArray(n);
        const hist = new Uint32Array(256);

        for (let y = 0; y < h; y++) {
            const y0 = Math.max(0, y - r);
            const y1 = Math.min(h - 1, y + r);
            const rowOff = y * w;
            for (let x = 0; x < w; x++) {
                const x0 = Math.max(0, x - r);
                const x1 = Math.min(w - 1, x + r);
                const area = (x1 - x0 + 1) * (y1 - y0 + 1);
                const sum = integral[(y1 + 1) * w1 + (x1 + 1)]
                          - integral[y0 * w1 + (x1 + 1)]
                          - integral[(y1 + 1) * w1 + x0]
                          + integral[y0 * w1 + x0];
                const localMean = sum / area;
                const val = gray[rowOff + x];

                // Gentle noise suppression (preserve small commas and thin Greek letter strokes)
                let out;
                if (val >= localMean - 2 && val > 140) {
                    out = 255;
                } else {
                    out = 225 * (val / Math.max(25, localMean));
                    if (out > 255) out = 255;
                    else if (out < 0) out = 0;
                }
                const iv = out | 0;
                norm[rowOff + x] = iv;
                hist[iv]++;
            }
        }

        let acc = 0, lo = 0, hi = 255;
        const loTarget = n * 0.015;
        const hiTarget = n * 0.90;
        for (let k = 0; k < 256; k++) {
            acc += hist[k];
            if (lo === 0 && acc >= loTarget) lo = k;
            if (acc >= hiTarget) { hi = k; break; }
        }
        const span = Math.max(20, hi - lo);
        const stretched = new Uint8ClampedArray(n);
        for (let i = 0; i < n; i++) {
            let v = ((norm[i] - lo) * 255) / span;
            if (v < 0) v = 0;
            else if (v > 255) v = 255;
            stretched[i] = v | 0;
        }

        // Gentle unsharp mask (avoids amplifying JPEG speckles) or adaptive B&W
        for (let y = 0; y < h; y++) {
            const ym = y > 0 ? y - 1 : 0;
            const yp = y < h - 1 ? y + 1 : h - 1;
            for (let x = 0; x < w; x++) {
                const idx = y * w + x;
                let finalV;
                if (binarize) {
                    finalV = stretched[idx] < 170 ? 0 : 255;
                } else {
                    const xm = x > 0 ? x - 1 : 0;
                    const xp = x < w - 1 ? x + 1 : w - 1;
                    const sharp = 1.8 * stretched[idx]
                        - 0.2 * (stretched[ym * w + x] + stretched[yp * w + x] + stretched[y * w + xm] + stretched[y * w + xp]);
                    finalV = sharp < 0 ? 0 : (sharp > 255 ? 255 : sharp | 0);
                }
                const p = idx * 4;
                d[p] = finalV;
                d[p + 1] = finalV;
                d[p + 2] = finalV;
                d[p + 3] = 255;
            }
        }

        ctx.putImageData(imgData, 0, 0);
        return canvas;
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function stopWebcam() {
        if (activeStream) {
            activeStream.getTracks().forEach(t => t.stop());
            activeStream = null;
        }
        const webcamBox = document.getElementById('dnWebcamContainer');
        if (webcamBox) webcamBox.classList.add('d-none');
    }

    function setStep(stepNum) {
        [1, 2, 3].forEach(n => {
            const el = document.getElementById('dnStep' + n);
            if (el) el.classList.toggle('d-none', n !== stepNum);
        });
    }

    function setOcrProgress(active, text, pct) {
        const box = document.getElementById('dnOcrProgress');
        const label = document.getElementById('dnOcrProgressText');
        const bar = document.getElementById('dnOcrProgressBar');
        if (!box) return;
        box.classList.toggle('d-none', !active);
        if (label && text) label.textContent = text;
        if (bar && typeof pct === 'number') {
            bar.style.width = Math.max(5, Math.min(100, pct)) + '%';
            bar.textContent = pct + '%';
        }
    }

    function renderColorCanvasForAi(img, rotationDeg, cropRect) {
        const rot = ((rotationDeg % 360) + 360) % 360;
        const swap = (rot === 90 || rot === 270);
        const natW = img.naturalWidth || img.width;
        const natH = img.naturalHeight || img.height;
        const rotW = swap ? natH : natW;
        const rotH = swap ? natW : natH;

        const fullCanvas = document.createElement('canvas');
        fullCanvas.width = rotW;
        fullCanvas.height = rotH;
        const fctx = fullCanvas.getContext('2d');
        fctx.save();
        fctx.translate(rotW / 2, rotH / 2);
        fctx.rotate((rot * Math.PI) / 180);
        fctx.drawImage(img, -natW / 2, -natH / 2, natW, natH);
        fctx.restore();

        const sx = cropRect ? Math.max(0, Math.round(cropRect.x * rotW)) : 0;
        const sy = cropRect ? Math.max(0, Math.round(cropRect.y * rotH)) : 0;
        const sw = cropRect ? Math.max(20, Math.round(cropRect.w * rotW)) : rotW;
        const sh = cropRect ? Math.max(20, Math.round(cropRect.h * rotH)) : rotH;

        const maxDim = 3000;
        const longest = Math.max(sw, sh);
        const scale = longest > maxDim ? (maxDim / longest) : 1;
        const w = Math.max(1, Math.round(sw * scale));
        const h = Math.max(1, Math.round(sh * scale));

        const out = document.createElement('canvas');
        out.width = w;
        out.height = h;
        const octx = out.getContext('2d');
        octx.fillStyle = '#ffffff';
        octx.fillRect(0, 0, w, h);
        octx.drawImage(fullCanvas, sx, sy, sw, sh, 0, 0, w, h);
        return out;
    }

    async function tryGeminiScan(blobOrFile, filename) {
        if (!currentConfig || !currentConfig.hasGeminiKey) {
            return { success: false, fallback: true };
        }
        try {
            const fd = new FormData();
            fd.append('file', blobOrFile, filename || 'delivery_note.jpg');
            fd.append('csrf_token', currentConfig.csrfToken);

            const url = `${currentConfig.baseUrl}/?route=/projects/${currentConfig.projectId}/tasks/scan-delivery-note-ai`;
            const resp = await fetch(url, { method: 'POST', body: fd });
            const res = await resp.json();
            if (res && res.success && Array.isArray(res.items) && res.items.length > 0) {
                return res;
            }
            return {
                success: false,
                fallback: !res || res.fallback !== false,
                message: (res && res.message) || 'Αδυναμία αναγνώρισης από Gemini AI'
            };
        } catch (err) {
            console.warn('Gemini scan fallback to OCR:', err);
            return {
                success: false,
                fallback: true,
                message: err.message || 'Σφάλμα δικτύου Gemini API'
            };
        }
    }

    async function applyParsedItemsToStep2(parsed, rawText, hintHtml, hintClass) {
        const rawBox = document.getElementById('dnRawOcrText');
        if (rawBox) {
            rawBox.value = (rawText || '').trim();
        }

        currentItems = (Array.isArray(parsed) && parsed.length > 0)
            ? parsed.map(it => ({
                product_code: String(it.product_code || '').trim(),
                name: String(it.name || '').trim(),
                quantity: Number(it.quantity) > 0 ? Number(it.quantity) : 1,
                unit: normalizeUnit(it.unit || 'τεμ'),
                unit_price: 1.00,
                catalog_material_id: it.catalog_material_id || null
            }))
            : [{ product_code: '', name: '', quantity: 1, unit: 'τεμ', unit_price: 1.00, catalog_material_id: null }];

        renderItemsTable();
        await refreshTasksForSelectedDate();
        setOcrProgress(false);
        setStep(2);

        const warnEl = document.getElementById('dnParseHint');
        if (warnEl) {
            warnEl.className = hintClass || 'alert alert-success py-2 small mb-3';
            warnEl.innerHTML = hintHtml || '';
        }
    }

    async function runOcrOnCurrentImage() {
        if (!currentImageEl) return;

        let geminiFallbackReason = '';
        if (currentConfig && currentConfig.hasGeminiKey) {
            setOcrProgress(true, 'Αναγνώριση με AI Vision (~99% ακρίβεια)...', 25);
            try {
                const colorCanvas = renderColorCanvasForAi(currentImageEl, currentRotation, currentCropRect);
                const previewImg = document.getElementById('dnPreviewThumb');
                if (previewImg) {
                    previewImg.src = colorCanvas.toDataURL('image/jpeg', 0.90);
                }

                // Prefer untouched raw photo file when no rotation/crop applied for maximum text sharpness
                const canUseOriginalFile = !currentCropRect && currentRotation === 0 && currentRawFile &&
                    currentRawFile.size > 0 && currentRawFile.size <= 6 * 1024 * 1024 &&
                    /^image\/(jpeg|jpg|png|webp)$/i.test(currentRawFile.type || '');

                const uploadPayload = canUseOriginalFile
                    ? currentRawFile
                    : await new Promise(resolve => colorCanvas.toBlob(resolve, 'image/jpeg', 0.93));
                const uploadName = canUseOriginalFile ? (currentRawFile.name || 'delivery_note.jpg') : 'delivery_note.jpg';

                if (uploadPayload) {
                    const aiRes = await tryGeminiScan(uploadPayload, uploadName);
                    if (aiRes.success && aiRes.items.length > 0) {
                        const engineLabel = aiRes.engine === 'deepseek' ? 'DeepSeek Vision AI' : 'Gemini Vision AI';
                        const modelLabel = aiRes.model ? ` (${escapeHtml(aiRes.model)})` : '';
                        const failoverNote = aiRes.fallback_from_error
                            ? `<br><span class="small text-muted"><i class="fas fa-exchange-alt me-1"></i>Εναλλαγή έπειτα από: ${escapeHtml(aiRes.fallback_from_error)}</span>`
                            : '';
                        await applyParsedItemsToStep2(
                            aiRes.items,
                            aiRes.raw_text || '',
                            `<i class="fas fa-magic me-1"></i><strong>${engineLabel}${modelLabel}</strong>: Αναγνωρίστηκαν <strong>${aiRes.items.length}</strong> υλικά (τιμή <strong>1,00 €</strong>). Ελέγξτε αν χρειάζεται και επιλέξτε ημέρα.${failoverNote}`,
                            'alert alert-success py-2 small mb-3'
                        );
                        return;
                    }
                    geminiFallbackReason = aiRes.message || 'Αδυναμία ανάγνωσης από AI API';
                }
            } catch (aiErr) {
                geminiFallbackReason = aiErr.message || 'Σφάλμα επικοινωνίας με AI API';
            }
        }

        setOcrProgress(true, 'Ευθυγράμμιση & βελτίωση εικόνας (Tesseract OCR)...', 12);
        const statusMap = {
            'loading tesseract core': 'Φόρτωση μηχανής OCR...',
            'initializing tesseract': 'Αρχικοποίηση αναγνώρισης...',
            'loading language traineddata': 'Φόρτωση ελληνικού λεξικού...',
            'initializing api': 'Προετοιμασία ελληνικών...',
            'recognizing text': 'Ανάγνωση ελληνικών υλικών & ποσοτήτων...'
        };

        try {
            const canvas1 = preprocessImageForOcr(currentImageEl, currentRotation, false, currentCropRect);
            const previewImg = document.getElementById('dnPreviewThumb');
            if (previewImg) {
                previewImg.src = canvas1.toDataURL('image/jpeg', 0.88);
            }

            const worker = await getOcrWorker((status, pct) => {
                const msg = statusMap[status] || 'Αναγνώριση κειμένου...';
                setOcrProgress(true, msg, Math.max(15, pct));
            });

            let res = await worker.recognize(canvas1);
            let parsed = parseGreekDeliveryNote(res.data);

            if (parsed.length === 0) {
                setOcrProgress(true, 'Δεύτερο πέρασμα υψηλής αντίθεσης...', 65);
                const canvas2 = preprocessImageForOcr(currentImageEl, currentRotation, true, currentCropRect);
                const res2 = await worker.recognize(canvas2);
                const parsed2 = parseGreekDeliveryNote(res2.data);
                if (parsed2.length > parsed.length) {
                    res = res2;
                    parsed = parsed2;
                }
            }

            if (geminiFallbackReason) {
                const warnBanner = `<i class="fas fa-exclamation-triangle me-1"></i><strong>Αποτυχία AI:</strong> ${escapeHtml(geminiFallbackReason)}.<br><span class="small">Έγινε εναλλαγή στο τοπικό <strong>Tesseract OCR</strong> (εντοπίστηκαν ${parsed.length} υλικά με χαμηλότερη ακρίβεια). Ελέγξτε τα keys στις Ρυθμίσεις → Σύστημα → Δοκιμή.</span>`;
                await applyParsedItemsToStep2(
                    parsed,
                    (res && res.data && res.data.text) ? res.data.text : '',
                    warnBanner,
                    'alert alert-warning py-2 small mb-3'
                );
            } else if (parsed.length === 0) {
                await applyParsedItemsToStep2(
                    [],
                    (res && res.data && res.data.text) ? res.data.text : '',
                    '<i class="fas fa-exclamation-triangle me-1"></i><strong>Tesseract OCR</strong>: Δεν εντοπίστηκαν αυτόματα υλικά. Χρησιμοποιήστε <strong>Επιλογή Πίνακα</strong> πάνω στον πίνακα υλικών ή <strong>90°</strong>.',
                    'alert alert-warning py-2 small mb-3'
                );
            } else {
                await applyParsedItemsToStep2(
                    parsed,
                    (res && res.data && res.data.text) ? res.data.text : '',
                    `<i class="fas fa-check-circle me-1"></i><strong>Tesseract OCR</strong>: Εντοπίστηκαν <strong>${parsed.length}</strong> υλικά (τιμή <strong>1,00 €</strong>). Ελέγξτε/διορθώστε αν χρειάζεται και επιλέξτε ημέρα.`,
                    'alert alert-success py-2 small mb-3'
                );
            }
        } catch (err) {
            console.error('Delivery note OCR error:', err);
            setOcrProgress(false);
            alert('Σφάλμα αναγνώρισης: ' + (err.message || err));
        }
    }

    async function handlePdfFile(file) {
        if (!file || !currentConfig) return;
        stopWebcam();

        if (currentConfig.hasGeminiKey && file.size <= 12 * 1024 * 1024) {
            setOcrProgress(true, 'Ανάγνωση PDF μέσω Google Gemini Vision AI...', 35);
            const aiRes = await tryGeminiScan(file, file.name || 'delivery_note.pdf');
            if (aiRes.success && aiRes.items.length > 0) {
                await applyParsedItemsToStep2(
                    aiRes.items,
                    aiRes.raw_text || '',
                    `<i class="fas fa-magic me-1"></i>Αναγνωρίστηκαν <strong>${aiRes.items.length}</strong> υλικά από το PDF μέσω <strong>Gemini Vision AI</strong> (τιμή <strong>1,00 €</strong>).`,
                    'alert alert-success py-2 small mb-3'
                );
                return;
            }
        }

        setOcrProgress(true, 'Ανάγνωση κειμένου από PDF δελτίο...', 45);
        try {
            const fd = new FormData();
            fd.append('pdf_file', file);
            fd.append('csrf_token', currentConfig.csrfToken);

            const url = `${currentConfig.baseUrl}/?route=/projects/${currentConfig.projectId}/tasks/parse-pdf-delivery-note`;
            const resp = await fetch(url, { method: 'POST', body: fd });
            const res = await resp.json();
            if (!res || !res.success) {
                throw new Error((res && res.message) || 'Αποτυχία ανάγνωσης PDF');
            }

            const parsed = parseGreekDeliveryNote({ text: res.text });
            if (parsed.length > 0) {
                await applyParsedItemsToStep2(
                    parsed,
                    res.text,
                    `<i class="fas fa-check-circle me-1"></i>Εντοπίστηκαν <strong>${parsed.length}</strong> υλικά από το PDF με τιμή <strong>1,00 €</strong>.`,
                    'alert alert-success py-2 small mb-3'
                );
            } else {
                await applyParsedItemsToStep2(
                    [],
                    res.text,
                    '<i class="fas fa-exclamation-triangle me-1"></i>Δεν εντοπίστηκαν αυτόματα γραμμές υλικών. Ελέγξτε το κείμενο OCR ή προσθέστε χειροκίνητα.',
                    'alert alert-warning py-2 small mb-3'
                );
            }
        } catch (err) {
            setOcrProgress(false);
            alert(err.message || err);
        }
    }

    function loadImageFromFile(file) {
        if (!file) return;
        if (file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '')) {
            handlePdfFile(file);
            return;
        }
        stopWebcam();
        currentRawFile = file;
        const reader = new FileReader();
        reader.onload = e => {
            const img = new Image();
            img.onload = () => {
                currentImageEl = img;
                currentRotation = 0;
                currentCropRect = null;
                const previewBox = document.getElementById('dnImagePreviewBox');
                const previewRaw = document.getElementById('dnPreviewOriginal');
                if (previewBox) previewBox.classList.remove('d-none');
                if (previewRaw) previewRaw.src = e.target.result;
                runOcrOnCurrentImage();
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    }

    // =========================================================================
    // INTERACTIVE TABLE CROP OVERLAY (Step 2 -> Crop Modal Area)
    // =========================================================================
    let cropDraft = null;
    function openCropMode() {
        if (!currentImageEl) return;
        const wrap = document.getElementById('dnCropBox');
        const canvas = document.getElementById('dnCropCanvas');
        if (!wrap || !canvas) return;

        const rot = ((currentRotation % 360) + 360) % 360;
        const swap = (rot === 90 || rot === 270);
        const natW = currentImageEl.naturalWidth || currentImageEl.width;
        const natH = currentImageEl.naturalHeight || currentImageEl.height;
        const rotW = swap ? natH : natW;
        const rotH = swap ? natW : natH;

        const maxDisplayW = 700;
        const dispScale = Math.min(1, maxDisplayW / rotW);
        const cw = Math.round(rotW * dispScale);
        const ch = Math.round(rotH * dispScale);

        canvas.width = cw;
        canvas.height = ch;

        const drawCropView = () => {
            const ctx = canvas.getContext('2d');
            ctx.save();
            ctx.clearRect(0, 0, cw, ch);
            ctx.translate(cw / 2, ch / 2);
            ctx.rotate((rot * Math.PI) / 180);
            const dw = swap ? ch : cw;
            const dh = swap ? cw : ch;
            ctx.drawImage(currentImageEl, -dw / 2, -dh / 2, dw, dh);
            ctx.restore();

            if (cropDraft && cropDraft.w > 0.02 && cropDraft.h > 0.02) {
                ctx.fillStyle = 'rgba(0,0,0,0.45)';
                ctx.fillRect(0, 0, cw, ch);
                const rx = cropDraft.x * cw;
                const ry = cropDraft.y * ch;
                const rw = cropDraft.w * cw;
                const rh = cropDraft.h * ch;

                ctx.save();
                ctx.beginPath();
                ctx.rect(rx, ry, rw, rh);
                ctx.clip();
                ctx.translate(cw / 2, ch / 2);
                ctx.rotate((rot * Math.PI) / 180);
                ctx.drawImage(currentImageEl, -dw / 2, -dh / 2, dw, dh);
                ctx.restore();

                ctx.strokeStyle = '#f59e0b';
                ctx.lineWidth = 2.5;
                ctx.strokeRect(rx, ry, rw, rh);
            }
        };

        cropDraft = currentCropRect ? { ...currentCropRect } : null;
        drawCropView();
        wrap.classList.remove('d-none');

        let dragging = false;
        let startX = 0, startY = 0;

        const getNormPos = ev => {
            const rect = canvas.getBoundingClientRect();
            const clientX = ev.touches ? ev.touches[0].clientX : ev.clientX;
            const clientY = ev.touches ? ev.touches[0].clientY : ev.clientY;
            return {
                x: Math.max(0, Math.min(1, (clientX - rect.left) / rect.width)),
                y: Math.max(0, Math.min(1, (clientY - rect.top) / rect.height))
            };
        };

        const onStart = ev => {
            ev.preventDefault();
            const p = getNormPos(ev);
            dragging = true;
            startX = p.x;
            startY = p.y;
            cropDraft = { x: p.x, y: p.y, w: 0, h: 0 };
            drawCropView();
        };
        const onMove = ev => {
            if (!dragging) return;
            ev.preventDefault();
            const p = getNormPos(ev);
            cropDraft = {
                x: Math.min(startX, p.x),
                y: Math.min(startY, p.y),
                w: Math.abs(p.x - startX),
                h: Math.abs(p.y - startY)
            };
            drawCropView();
        };
        const onEnd = () => { dragging = false; };

        canvas.onmousedown = onStart;
        canvas.onmousemove = onMove;
        canvas.onmouseup = onEnd;
        canvas.ontouchstart = onStart;
        canvas.ontouchmove = onMove;
        canvas.ontouchend = onEnd;
    }

    function buildUnitOptionsHtml(selectedUnit) {
        const units = (currentConfig && currentConfig.units) ? currentConfig.units : {
            'τεμ': 'Τεμάχια (τεμ)',
            'μ': 'Μέτρα (μ)',
            'μ²': 'Τ.Μ. (μ²)',
            'μ³': 'Κ.Μ. (μ³)',
            'κιλά': 'Κιλά',
            'λίτρα': 'Λίτρα',
            'σετ': 'Σετ',
            'κουτί': 'Κουτί',
            'ρολό': 'Ρολό',
            'σακί': 'Σακί',
            'κιβώτιο': 'Κιβώτιο',
            'παλέτα': 'Παλέτα',
            'φύλλο': 'Φύλλο'
        };
        let html = '';
        for (const [val, label] of Object.entries(units)) {
            const sel = val === selectedUnit ? ' selected' : '';
            html += `<option value="${escapeHtml(val)}"${sel}>${escapeHtml(label)}</option>`;
        }
        return html;
    }

    function renderItemsTable() {
        const tbody = document.getElementById('dnItemsBody');
        if (!tbody) return;
        tbody.innerHTML = '';

        currentItems.forEach((item, idx) => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td style="width:105px;">
                    <input type="text" class="form-control form-control-sm font-monospace dn-item-code"
                           data-idx="${idx}" value="${escapeHtml(item.product_code || '')}"
                           placeholder="Κωδικός">
                </td>
                <td class="position-relative">
                    <input type="text" class="form-control form-control-sm dn-item-name"
                           data-idx="${idx}" value="${escapeHtml(item.name)}"
                           placeholder="Όνομα υλικού..." required>
                    <div class="dn-ac-dropdown shadow-sm" style="display:none;position:absolute;left:0;right:0;top:100%;z-index:1060;background:#fff;border:1px solid #cbd5e1;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;"></div>
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end dn-item-qty"
                           data-idx="${idx}" value="${item.quantity}">
                </td>
                <td style="width:115px;">
                    <select class="form-select form-select-sm dn-item-unit" data-idx="${idx}">
                        ${buildUnitOptionsHtml(item.unit || 'τεμ')}
                    </select>
                </td>
                <td style="width:85px;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end dn-item-price"
                           data-idx="${idx}" value="${Number(item.unit_price ?? 1).toFixed(2)}">
                </td>
                <td style="width:40px;" class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger dn-remove-row" data-idx="${idx}" title="Αφαίρεση">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(tr);

            const nameInput = tr.querySelector('.dn-item-name');
            const acBox = tr.querySelector('.dn-ac-dropdown');
            wireRowAutocomplete(nameInput, acBox, idx);
        });

        tbody.querySelectorAll('.dn-item-code').forEach(inp => {
            inp.addEventListener('input', e => {
                const i = Number(e.target.dataset.idx);
                if (currentItems[i]) {
                    currentItems[i].product_code = e.target.value;
                }
            });
        });

        tbody.querySelectorAll('.dn-item-name').forEach(inp => {
            inp.addEventListener('input', e => {
                const i = Number(e.target.dataset.idx);
                if (currentItems[i]) {
                    currentItems[i].name = e.target.value;
                    currentItems[i].catalog_material_id = null;
                }
            });
        });
        tbody.querySelectorAll('.dn-item-qty').forEach(inp => {
            inp.addEventListener('input', e => {
                const i = Number(e.target.dataset.idx);
                if (currentItems[i]) currentItems[i].quantity = parseFloat(e.target.value) || 0;
            });
        });
        tbody.querySelectorAll('.dn-item-unit').forEach(sel => {
            sel.addEventListener('change', e => {
                const i = Number(e.target.dataset.idx);
                if (currentItems[i]) currentItems[i].unit = e.target.value;
            });
        });
        tbody.querySelectorAll('.dn-item-price').forEach(inp => {
            inp.addEventListener('input', e => {
                const i = Number(e.target.dataset.idx);
                if (currentItems[i]) currentItems[i].unit_price = parseFloat(e.target.value) || 0;
            });
        });
        tbody.querySelectorAll('.dn-remove-row').forEach(btn => {
            btn.addEventListener('click', e => {
                const i = Number(e.currentTarget.dataset.idx);
                currentItems.splice(i, 1);
                renderItemsTable();
            });
        });
    }

    function wireRowAutocomplete(input, dropdown, idx) {
        let timer = null;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 2) {
                dropdown.style.display = 'none';
                return;
            }
            timer = setTimeout(async () => {
                try {
                    const base = currentConfig ? currentConfig.baseUrl : '';
                    const resp = await fetch(`${base}?route=/api/materials/search&q=${encodeURIComponent(q)}&limit=8`);
                    if (!resp.ok) return;
                    const list = await resp.json();
                    if (!Array.isArray(list) || list.length === 0) {
                        dropdown.style.display = 'none';
                        return;
                    }
                    dropdown.innerHTML = list.map((m, mIdx) => `
                        <div class="px-2 py-1 border-bottom dn-ac-opt" data-midx="${mIdx}" style="cursor:pointer;font-size:0.85rem;">
                            <strong>${escapeHtml(m.name)}</strong>
                            ${m.unit ? `<span class="badge bg-secondary ms-1">${escapeHtml(m.unit)}</span>` : ''}
                        </div>
                    `).join('');
                    dropdown.style.display = 'block';
                    dropdown.querySelectorAll('.dn-ac-opt').forEach(opt => {
                        opt.addEventListener('mousedown', ev => {
                            ev.preventDefault();
                            const mat = list[Number(opt.dataset.midx)];
                            if (mat && currentItems[idx]) {
                                currentItems[idx].name = mat.name;
                                currentItems[idx].catalog_material_id = mat.id;
                                if (mat.unit) {
                                    const nu = normalizeUnit(mat.unit);
                                    if (nu) currentItems[idx].unit = nu;
                                }
                                renderItemsTable();
                            }
                            dropdown.style.display = 'none';
                        });
                    });
                } catch (_) {
                    dropdown.style.display = 'none';
                }
            }, 220);
        });
        input.addEventListener('blur', () => {
            setTimeout(() => { dropdown.style.display = 'none'; }, 150);
        });
    }

    function normalizeDateToIso(raw) {
        const s = String(raw || '').trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
        const m = s.match(/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/);
        if (m) {
            return `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`;
        }
        return '';
    }

    async function refreshTasksForSelectedDate() {
        if (!currentConfig) return;
        const dateEl = document.getElementById('dnTaskDate');
        const targetBox = document.getElementById('dnDayTaskPicker');
        if (!dateEl || !targetBox) return;

        const dateVal = normalizeDateToIso(dateEl.value);
        if (!dateVal) return;

        targetBox.innerHTML = '<div class="text-muted small"><i class="fas fa-spinner fa-spin me-1"></i>Έλεγχος εργασιών ημέρας...</div>';

        try {
            const url = `${currentConfig.baseUrl}/?route=/projects/${currentConfig.projectId}/tasks/tasks-by-date&date=${encodeURIComponent(dateVal)}`;
            const resp = await fetch(url);
            const data = await resp.json();
            const tasks = (data && data.success && Array.isArray(data.tasks)) ? data.tasks : [];

            if (tasks.length === 0) {
                targetBox.innerHTML = `
                    <input type="hidden" id="dnTargetMode" value="new">
                    <div class="alert alert-info py-2 px-3 small mb-2">
                        <i class="fas fa-calendar-plus me-1"></i>
                        Δεν υπάρχει εργασία για αυτή τη μέρα — θα δημιουργηθεί αυτόματα νέα εργασία:
                    </div>
                    <input type="text" class="form-control form-control-sm" id="dnNewTaskDesc"
                           value="Υλικά από Δελτίο Αποστολής" placeholder="Περιγραφή εργασίας...">
                `;
            } else {
                const optionsHtml = tasks.map((t, i) => `
                    <option value="${t.id}" ${i === 0 ? 'selected' : ''}>
                        ${escapeHtml(t.description)} (${t.materials_count || 0} υλικά)
                    </option>
                `).join('');

                targetBox.innerHTML = `
                    <div class="mb-2">
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="dnTargetModeRadio" id="dnModeExisting" value="existing" checked>
                            <label class="form-check-label small fw-semibold" for="dnModeExisting">Προσθήκη σε υπάρχουσα εργασία της μέρας</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="dnTargetModeRadio" id="dnModeNew" value="new">
                            <label class="form-check-label small fw-semibold" for="dnModeNew">Δημιουργία νέας εργασίας</label>
                        </div>
                    </div>
                    <div id="dnExistingTaskWrap">
                        <select class="form-select form-select-sm" id="dnExistingTaskSelect">${optionsHtml}</select>
                    </div>
                    <div id="dnNewTaskWrap" class="d-none">
                        <input type="text" class="form-control form-control-sm" id="dnNewTaskDesc"
                               value="Υλικά από Δελτίο Αποστολής" placeholder="Περιγραφή νέας εργασίας...">
                    </div>
                `;

                const rEx = document.getElementById('dnModeExisting');
                const rNw = document.getElementById('dnModeNew');
                const wEx = document.getElementById('dnExistingTaskWrap');
                const wNw = document.getElementById('dnNewTaskWrap');
                [rEx, rNw].forEach(r => r.addEventListener('change', () => {
                    const isNew = rNw.checked;
                    wEx.classList.toggle('d-none', isNew);
                    wNw.classList.toggle('d-none', !isNew);
                }));
            }
        } catch (err) {
            targetBox.innerHTML = `
                <input type="hidden" id="dnTargetMode" value="new">
                <input type="text" class="form-control form-control-sm" id="dnNewTaskDesc"
                       value="Υλικά από Δελτίο Αποστολής">
            `;
        }
    }

    async function saveScannedMaterials() {
        if (!currentConfig) return;
        const cleanItems = currentItems
            .map(it => ({
                product_code: String(it.product_code || '').trim(),
                name: String(it.name || '').trim(),
                quantity: parseFloat(it.quantity) || 0,
                unit: it.unit || 'τεμ',
                unit_price: (it.unit_price !== '' && !isNaN(parseFloat(it.unit_price))) ? parseFloat(it.unit_price) : 1.00,
                catalog_material_id: it.catalog_material_id || null
            }))
            .filter(it => it.name !== '' && it.quantity > 0);

        if (cleanItems.length === 0) {
            alert('Παρακαλώ συμπληρώστε τουλάχιστον ένα υλικό με έγκυρο όνομα και ποσότητα.');
            return;
        }

        const taskDate = normalizeDateToIso(document.getElementById('dnTaskDate')?.value);
        if (!taskDate) {
            alert('Παρακαλώ επιλέξτε έγκυρη ημερομηνία (μέρα).');
            return;
        }

        const modeRadioNew = document.getElementById('dnModeNew');
        const hiddenMode = document.getElementById('dnTargetMode');
        const targetMode = (modeRadioNew && !modeRadioNew.checked) ? 'existing'
            : (hiddenMode && hiddenMode.value === 'existing' ? 'existing' : 'new');

        const taskId = targetMode === 'existing'
            ? (document.getElementById('dnExistingTaskSelect')?.value || 0)
            : 0;
        const taskDesc = document.getElementById('dnNewTaskDesc')?.value?.trim() || 'Υλικά από Δελτίο Αποστολής';

        const saveBtn = document.getElementById('dnSaveBtn');
        if (saveBtn) {
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Αποθήκευση...';
        }

        try {
            const url = `${currentConfig.baseUrl}/?route=/projects/${currentConfig.projectId}/tasks/import-delivery-note`;
            const resp = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': currentConfig.csrfToken
                },
                body: JSON.stringify({
                    csrf_token: currentConfig.csrfToken,
                    task_date: taskDate,
                    target_mode: targetMode,
                    task_id: taskId,
                    task_description: taskDesc,
                    items: cleanItems
                })
            });
            const res = await resp.json();
            if (!res || !res.success) {
                throw new Error((res && res.message) || 'Αποτυχία αποθήκευσης');
            }

            const msgEl = document.getElementById('dnSavedSummary');
            if (msgEl) {
                msgEl.innerHTML = `<strong>${escapeHtml(res.message)}</strong><br><small class="text-muted">Εργασία: ${escapeHtml(res.task_description)}</small>`;
            }
            setStep(3);
        } catch (err) {
            alert('Σφάλμα: ' + (err.message || err));
        } finally {
            if (saveBtn) {
                saveBtn.disabled = false;
                saveBtn.innerHTML = '<i class="fas fa-save me-1"></i>Αποθήκευση Υλικών';
            }
        }
    }

    function resetForAnotherReceipt() {
        stopWebcam();
        currentImageEl = null;
        currentRawFile = null;
        currentRotation = 0;
        currentCropRect = null;
        currentItems = [];
        setOcrProgress(false);
        const fileInp = document.getElementById('dnCameraInput');
        const fileUpload = document.getElementById('dnFileInput');
        const previewBox = document.getElementById('dnImagePreviewBox');
        const cropBox = document.getElementById('dnCropBox');
        if (fileInp) fileInp.value = '';
        if (fileUpload) fileUpload.value = '';
        if (previewBox) previewBox.classList.add('d-none');
        if (cropBox) cropBox.classList.add('d-none');
        setStep(1);
    }

    async function startLiveWebcam() {
        const container = document.getElementById('dnWebcamContainer');
        const video = document.getElementById('dnWebcamVideo');
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !video) {
            document.getElementById('dnCameraInput')?.click();
            return;
        }
        try {
            stopWebcam();
            activeStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                audio: false
            });
            video.srcObject = activeStream;
            container.classList.remove('d-none');
        } catch (err) {
            document.getElementById('dnCameraInput')?.click();
        }
    }

    function captureFromWebcam() {
        const video = document.getElementById('dnWebcamVideo');
        if (!video || !video.videoWidth) return;
        const c = document.createElement('canvas');
        c.width = video.videoWidth;
        c.height = video.videoHeight;
        c.getContext('2d').drawImage(video, 0, 0);
        const dataUrl = c.toDataURL('image/jpeg', 0.92);
        stopWebcam();

        const img = new Image();
        img.onload = () => {
            currentImageEl = img;
            currentRawFile = null;
            currentRotation = 0;
            currentCropRect = null;
            const previewBox = document.getElementById('dnImagePreviewBox');
            const previewRaw = document.getElementById('dnPreviewOriginal');
            if (previewBox) previewBox.classList.remove('d-none');
            if (previewRaw) previewRaw.src = dataUrl;
            runOcrOnCurrentImage();
        };
        img.src = dataUrl;
    }

    global.initDeliveryNoteScanner = function (config) {
        currentConfig = config;
        const modalEl = document.getElementById('deliveryNoteScannerModal');
        if (!modalEl) return;

        modalEl.addEventListener('hidden.bs.modal', stopWebcam);

        document.getElementById('dnCameraInput')?.addEventListener('change', e => {
            if (e.target.files && e.target.files[0]) loadImageFromFile(e.target.files[0]);
        });
        document.getElementById('dnFileInput')?.addEventListener('change', e => {
            if (e.target.files && e.target.files[0]) loadImageFromFile(e.target.files[0]);
        });
        document.getElementById('dnOpenWebcamBtn')?.addEventListener('click', startLiveWebcam);
        document.getElementById('dnSnapWebcamBtn')?.addEventListener('click', captureFromWebcam);
        document.getElementById('dnCloseWebcamBtn')?.addEventListener('click', stopWebcam);

        document.getElementById('dnRotateBtn')?.addEventListener('click', () => {
            if (!currentImageEl) return;
            currentRotation = (currentRotation + 90) % 360;
            currentCropRect = null;
            runOcrOnCurrentImage();
        });
        document.getElementById('dnRotateStep2Btn')?.addEventListener('click', () => {
            if (!currentImageEl) return;
            currentRotation = (currentRotation + 90) % 360;
            currentCropRect = null;
            runOcrOnCurrentImage();
        });

        document.getElementById('dnOpenCropBtn')?.addEventListener('click', openCropMode);
        document.getElementById('dnCancelCropBtn')?.addEventListener('click', () => {
            document.getElementById('dnCropBox')?.classList.add('d-none');
        });
        document.getElementById('dnApplyCropBtn')?.addEventListener('click', () => {
            if (cropDraft && cropDraft.w > 0.03 && cropDraft.h > 0.03) {
                currentCropRect = { ...cropDraft };
            }
            document.getElementById('dnCropBox')?.classList.add('d-none');
            setStep(1);
            runOcrOnCurrentImage();
        });
        document.getElementById('dnResetCropBtn')?.addEventListener('click', () => {
            currentCropRect = null;
            cropDraft = null;
            document.getElementById('dnCropBox')?.classList.add('d-none');
            setStep(1);
            runOcrOnCurrentImage();
        });

        document.getElementById('dnAddRowBtn')?.addEventListener('click', () => {
            currentItems.push({ name: '', quantity: 1, unit: 'τεμ', unit_price: 1.00, catalog_material_id: null });
            renderItemsTable();
        });

        const dateInp = document.getElementById('dnTaskDate');
        dateInp?.addEventListener('change', refreshTasksForSelectedDate);
        dateInp?.addEventListener('input', () => {
            if (normalizeDateToIso(dateInp.value)) refreshTasksForSelectedDate();
        });
        document.getElementById('dnSaveBtn')?.addEventListener('click', saveScannedMaterials);
        document.getElementById('dnAnotherBtn')?.addEventListener('click', resetForAnotherReceipt);
        document.getElementById('dnBackToScanBtn')?.addEventListener('click', resetForAnotherReceipt);
        document.getElementById('dnFinishBtn')?.addEventListener('click', () => {
            if (global.location.pathname.includes('/tasks') || (global.location.search || '').includes('/tasks')) {
                global.location.reload();
                return;
            }
            const targetUrl = new URL(global.location.href);
            targetUrl.searchParams.set('tab', 'materials');
            global.location.href = targetUrl.toString();
        });
    };

    global.openDeliveryNoteScannerModal = function () {
        resetForAnotherReceipt();
        const modalEl = document.getElementById('deliveryNoteScannerModal');
        if (!modalEl) return;
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    };
})(typeof window !== 'undefined' ? window : this);
