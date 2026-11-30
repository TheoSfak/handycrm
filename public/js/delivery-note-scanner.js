/**
 * Greek Delivery Note (Δελτίο Αποστολής) Camera / Image OCR Scanner
 * - Client-side CV image enhancement (shadow normalization, contrast stretch, 3x3 sharpen)
 * - Tesseract.js v5 (ell + eng, tessdata_best) with bounding-box row reconstruction
 * - Greek homoglyph repair + ERP column parser (Name, Quantity, Unit)
 * - Interactive modal workflow: Capture -> Preview/Edit (1.00€) -> Pick Day/Task -> Save -> Scan Another / Done
 */
(function (global) {
    'use strict';

    const TESSERACT_CDN = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
    const TESSDATA_BEST = 'https://tessdata.projectnaptha.com/4.0.0_best';

    // Canonical units matching classes/MaterialUnits.php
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

    // Latin -> Greek homoglyph repair map (applied ONLY inside predominantly Greek words)
    const LATIN_TO_GREEK = {
        'A': 'Α', 'B': 'Β', 'E': 'Ε', 'Z': 'Ζ', 'H': 'Η', 'I': 'Ι', 'K': 'Κ',
        'M': 'Μ', 'N': 'Ν', 'O': 'Ο', 'P': 'Ρ', 'T': 'Τ', 'X': 'Χ', 'Y': 'Υ',
        'a': 'α', 'e': 'ε', 'i': 'ι', 'o': 'ο', 'p': 'ρ', 'k': 'κ', 'v': 'ν', 'x': 'χ', 'y': 'υ'
    };

    const HEADER_KEYWORDS = [
        'περιγραφη', 'ειδος', 'ειδη', 'ποσοτητα', 'ποσοτ', 'μοναδα', 'μ.μ', 'μμ', 'κωδικος', 'κωδ', 'αξια', 'τιμη'
    ];

    const STOP_LINE_KEYWORDS = [
        'αφμ', 'α.φ.μ', 'δου', 'δ.ο.υ', 'γεμη', 'γ.ε.μ.η', 'iban', 'swift', 'bic',
        'τηλ', 'τηλεφ', 'φαξ', 'fax', 'email', 'e-mail', 'www.', 'http',
        'σκοπος διακινησ', 'τοπος φορτωσ', 'τοπος προορισμ', 'διευθυνση', 'οδος', 'λεωφ',
        'παραληπτ', 'εκδοτ', 'πελατ', 'υπογραφ', 'παρατηρησ', 'πινακιδ', 'αυτοκινητ', 'οδηγος',
        'ημερομην', 'ωρα εκδοσ', 'σειρα', 'αρ. παραστ', 'αριθμος παραστ', 'σελιδα',
        'συνολο', 'υποσυνολο', 'καθαρη αξια', 'αξια προ εκπτ', 'εκπτωση', 'φπα', 'φ.π.α',
        'πληρωτεο', 'προηγουμενο', 'υπολοιπο', 'μεταφορα σε', 'εκ μεταφορασ', 'συνολικη ποσοτ',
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
        // Do not alter tokens that look like dimensions/codes/units (e.g. 3x2.5, ABB, NYM-J, IP65, kVA)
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

        // Collapse spaced-out single uppercase Greek/Latin letters (4+ chars, single-space separated)
        // BEFORE collapsing multi-spaces, so separate words ("Κ Α Λ Ω Δ Ι Ο  U T P") stay separate.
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
        // Common OCR confusion: ΤΕΜ read as TEM or Τ3Μ or ΤΕΠ
        if (/^(tem|t3m|τεπ|τ3μ)$/i.test(clean)) return 'τεμ';
        return null;
    }

    function parseGreekNumber(str) {
        if (!str) return null;
        let s = String(str).trim().replace(/\s+/g, '');
        if (!/^\d+(?:[.,]\d{1,3})*$/.test(s)) return null;

        // Handle thousand-dot + comma-decimal (1.250,50) or simple decimal (12,50 / 12.50)
        if (s.includes(',') && s.includes('.')) {
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (s.includes(',')) {
            const parts = s.split(',');
            if (parts.length === 2 && parts[1].length <= 3) {
                s = parts[0] + '.' + parts[1];
            } else {
                s = s.replace(/,/g, '');
            }
        } else if (s.includes('.')) {
            const parts = s.split('.');
            if (parts.length === 2 && parts[1].length === 3 && parseInt(parts[0], 10) >= 1) {
                // Could be 1.000 (thousand) vs 1.250; keep if < 100 as decimal or parse float
                s = s;
            }
        }
        const num = parseFloat(s);
        return Number.isFinite(num) && num > 0 ? num : null;
    }

    function isProtectedSpecToken(tok) {
        // Technical specs inside product names that should NOT be parsed as row quantity
        return /^\d+[xχ\*]\d+/i.test(tok) ||
            /^\d+(?:[.,]\d+)?\s*(?:mm|cm|kw|kva|kvar|w|v|a|ma|hz|mah|bar|ip\d*|gb|mb)$/i.test(tok) ||
            /^[Φφ]\d+/i.test(tok) ||
            /^ip\d{2}$/i.test(tok);
    }

    function isMoneyOrTaxToken(tok) {
        return /%$/.test(tok) || /[€$£]/.test(tok) || /^eur$/i.test(tok);
    }

    function isLeadingCodeOrIndex(tok) {
        const clean = tok.replace(/[.)]+$/, '');
        if (/^\d{1,2}$/.test(clean)) return true; // line number 1, 2, 01
        if (/^\d{4,}$/.test(clean)) return true; // numeric SKU/barcode 001245
        if (/^[A-Za-z0-9]{1,5}[\-\.\/][A-Za-z0-9\-\.\/]{2,}$/.test(clean) && /\d/.test(clean) && !/[xχ]/i.test(clean)) {
            return true; // SKU like EL-104 or 01.02.003
        }
        return false;
    }

    /**
     * Reconstruct crisp visual horizontal rows from Tesseract word bounding boxes.
     */
    function reconstructVisualRows(ocrData) {
        const words = (ocrData && Array.isArray(ocrData.words)) ? ocrData.words : [];
        if (words.length === 0) {
            return String((ocrData && ocrData.text) || '')
                .split(/\r?\n/)
                .map(t => ({ text: t, segments: [t] }));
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
        const yTol = Math.max(8, medianH * 0.58);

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
            const colGap = Math.max(22, medianH * 1.45);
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
                segments
            };
        });
    }

    function isHeaderRow(normLine) {
        let hits = 0;
        for (const kw of HEADER_KEYWORDS) {
            if (normLine.includes(kw)) hits++;
        }
        return hits >= 2;
    }

    function isNoiseLine(normLine) {
        if (!normLine || normLine.length < 3) return true;
        // Must contain at least 2 letters
        const letters = normLine.match(/[a-z\u03b1-\u03c9]/g) || [];
        if (letters.length < 2) return true;
        for (const stop of STOP_LINE_KEYWORDS) {
            if (normLine.includes(stop)) return true;
        }
        // Date-only or phone-only lines
        if (/^\s*\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{2,4}\s*$/.test(normLine)) return true;
        return false;
    }

    /**
     * Parse reconstructed OCR rows (or plain text lines) into structured delivery-note material items.
     */
    function parseGreekDeliveryNote(ocrData) {
        const rawRows = reconstructVisualRows(ocrData);
        const cleanedRows = rawRows.map(r => ({
            text: repairGreekOcrLine(r.text),
            segments: r.segments.map(repairGreekOcrLine).filter(Boolean)
        })).filter(r => r.text.length > 0);

        // Find table header index if present to skip company info block above table
        let startIdx = 0;
        for (let i = 0; i < cleanedRows.length; i++) {
            const norm = stripAccents(cleanedRows[i].text);
            if (isHeaderRow(norm)) {
                startIdx = i + 1;
                break;
            }
        }

        const items = [];
        for (let i = startIdx; i < cleanedRows.length; i++) {
            const row = cleanedRows[i];
            const norm = stripAccents(row.text);

            // Stop if we clearly hit the totals block after already finding items
            if (items.length > 0 && /^(?:συνολο|υποσυνολο|καθαρη αξια|πληρωτεο|παρατηρησεις)/.test(norm)) {
                break;
            }
            if (isHeaderRow(norm) || isNoiseLine(norm)) continue;

            const parsed = parseSingleItemRow(row.text, row.segments);
            if (parsed) {
                items.push(parsed);
            }
        }

        // If header detection skipped everything (e.g., partial photo without table header), retry from 0
        if (items.length === 0 && startIdx > 0) {
            for (let i = 0; i < cleanedRows.length; i++) {
                const row = cleanedRows[i];
                const norm = stripAccents(row.text);
                if (isHeaderRow(norm) || isNoiseLine(norm)) continue;
                const parsed = parseSingleItemRow(row.text, row.segments);
                if (parsed) items.push(parsed);
            }
        }

        return items;
    }

    function parseSingleItemRow(lineText, segments) {
        // Tokenize line
        let tokens = lineText.split(/\s+/).filter(Boolean);
        if (tokens.length === 0) return null;

        // Drop leading row index or SKU code when followed by descriptive text
        while (tokens.length > 1 && isLeadingCodeOrIndex(tokens[0])) {
            tokens.shift();
        }
        if (tokens.length === 0) return null;

        // Strip trailing VAT% or currency markers from the right edge (price / value columns)
        let working = tokens.slice();
        while (working.length > 1 && isMoneyOrTaxToken(working[working.length - 1])) {
            working.pop();
        }

        // Scan from the right to separate trailing numeric columns & unit from the description
        // Typical ERP row tail:
        //   [Name...] [Unit] [Qty] [Price] [Discount] [Total]
        //   [Name...] [Qty] [Unit] [Price] [Total]
        //   [Name...] [Qty]
        let detectedUnit = null;
        let unitTokenIdx = -1;
        let numericTail = []; // { index, value, raw }
        let cutIndex = working.length;

        // Walk backward through trailing numeric/unit tokens (stop once we hit descriptive words)
        for (let idx = working.length - 1; idx >= 1; idx--) {
            const tok = working[idx];
            if (isProtectedSpecToken(tok)) {
                break;
            }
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
            // Ignore isolated punctuation separators between columns
            if (/^[\-\|\/]+$/.test(tok)) {
                cutIndex = idx;
                continue;
            }
            break;
        }

        // Also check one token just before cutIndex if unit appeared right before numbers
        if (cutIndex >= 2 && !detectedUnit) {
            const maybeUnit = normalizeUnit(working[cutIndex - 1]);
            if (maybeUnit) {
                detectedUnit = maybeUnit;
                unitTokenIdx = cutIndex - 1;
                cutIndex -= 1;
            }
        }

        // If a unit was detected, anchor quantity relative to the unit token:
        // - If numbers precede the unit (e.g. "CAT 6 2,50 ΚΟΥΤΙ" or "Ασφάλεια 12 ΤΕΜ 4,20"),
        //   the number immediately BEFORE the unit is the quantity, and any earlier numbers stay in the name!
        // - If numbers follow the unit (e.g. "Καλώδιο Μ 150,00 0,85"), the number immediately AFTER the unit is quantity.
        let quantity = 1;
        if (numericTail.length >= 1) {
            if (unitTokenIdx >= 0) {
                const beforeUnit = numericTail.filter(n => n.index < unitTokenIdx);
                const afterUnit = numericTail.filter(n => n.index > unitTokenIdx);
                if (beforeUnit.length > 0) {
                    const qtyEntry = beforeUnit[beforeUnit.length - 1];
                    quantity = qtyEntry.value;
                    // Any numbers earlier than qtyEntry (e.g. "6" in "CAT 6") belong to the product name!
                    if (qtyEntry.index > cutIndex) {
                        cutIndex = qtyEntry.index;
                    }
                } else if (afterUnit.length > 0) {
                    quantity = afterUnit[0].value;
                }
            } else {
                quantity = numericTail[0].value;
                if (quantity > 50000 && numericTail.length > 1) {
                    quantity = numericTail[1].value;
                }
            }
        }

        let nameTokens = working.slice(0, cutIndex);

        // If numericTail is empty, check if segments give a cleaner column split
        if (numericTail.length === 0 && Array.isArray(segments) && segments.length >= 2) {
            const tailSeg = segments[segments.length - 1];
            const segNum = parseGreekNumber(tailSeg);
            if (segNum !== null && segNum < 100000) {
                quantity = segNum;
            }
        }

        const name = nameTokens.join(' ').replace(/^[\s\-–•.:]+|[\s\-–•.:]+$/g, '').trim();
        const nameLetters = name.match(/[A-Za-z\u0370-\u03FF]/g) || [];
        if (name.length < 2 || nameLetters.length < 2) {
            return null;
        }

        // Avoid capturing pure numeric/date noise that slipped through
        if (/^(?:\d+[.,]?\d*\s*)+$/.test(name)) {
            return null;
        }

        return {
            name,
            quantity: Number(quantity.toFixed(2)),
            unit: detectedUnit || 'τεμ',
            unit_price: 1.00,
            catalog_material_id: null
        };
    }

    // Export pure parser helpers for Node.js unit testing
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            repairGreekOcrLine,
            parseGreekDeliveryNote,
            parseSingleItemRow,
            normalizeUnit,
            parseGreekNumber
        };
    }

    if (typeof global.document === 'undefined') {
        return; // Running in Node test environment
    }

    // =========================================================================
    // BROWSER CV IMAGE PREPROCESSING & MODAL CONTROLLER
    // =========================================================================
    let tesseractLoadPromise = null;
    let tesseractWorker = null;
    let activeStream = null;
    let currentImageEl = null;
    let currentRotation = 0;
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
            // Fallback to default jsDelivr fast traineddata if tessdata_best is blocked/unreachable
            tesseractWorker = await Tesseract.createWorker('ell+eng', 1, { logger });
        }

        await tesseractWorker.setParameters({
            tessedit_pageseg_mode: '4',
            preserve_interword_spaces: '1'
        });

        return tesseractWorker;
    }

    /**
     * Enhance camera photo for Greek OCR:
     * 1) Resize longest side to ~2100px
     * 2) Grayscale + integral-image local illumination normalization (removes shadows)
     * 3) Percentile contrast stretch + 3x3 unsharp filter
     * 4) Optional high-contrast adaptive threshold pass
     */
    function preprocessImageForOcr(img, rotationDeg, binarize) {
        const rot = ((rotationDeg % 360) + 360) % 360;
        const swap = (rot === 90 || rot === 270);
        const srcW = swap ? img.naturalHeight || img.height : img.naturalWidth || img.width;
        const srcH = swap ? img.naturalWidth || img.width : img.naturalHeight || img.height;

        const maxDim = 2200;
        const minDim = 1500;
        const longest = Math.max(srcW, srcH);
        let scale = 1;
        if (longest > maxDim) scale = maxDim / longest;
        else if (longest < minDim) scale = Math.min(2.2, minDim / longest);

        const w = Math.max(1, Math.round(srcW * scale));
        const h = Math.max(1, Math.round(srcH * scale));

        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });

        ctx.save();
        ctx.translate(w / 2, h / 2);
        ctx.rotate((rot * Math.PI) / 180);
        const drawW = swap ? h : w;
        const drawH = swap ? w : h;
        ctx.drawImage(img, -drawW / 2, -drawH / 2, drawW, drawH);
        ctx.restore();

        const imgData = ctx.getImageData(0, 0, w, h);
        const d = imgData.data;
        const n = w * h;
        const gray = new Float32Array(n);

        for (let i = 0, p = 0; i < n; i++, p += 4) {
            gray[i] = 0.299 * d[p] + 0.587 * d[p + 1] + 0.114 * d[p + 2];
        }

        // 2D Integral image for fast O(N) local illumination correction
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

        const r = Math.max(18, Math.round(Math.min(w, h) * 0.025));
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
                // Normalize shadow & boost ink vs paper
                let out = 215 * (val / Math.max(25, localMean));
                if (out > 255) out = 255;
                else if (out < 0) out = 0;
                const iv = out | 0;
                norm[rowOff + x] = iv;
                hist[iv]++;
            }
        }

        // Contrast stretch (2nd percentile -> 0, 94th percentile -> 255)
        let acc = 0, lo = 0, hi = 255;
        const loTarget = n * 0.02;
        const hiTarget = n * 0.94;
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

        // 3x3 sharpening (or adaptive binary if requested)
        for (let y = 0; y < h; y++) {
            const ym = y > 0 ? y - 1 : 0;
            const yp = y < h - 1 ? y + 1 : h - 1;
            for (let x = 0; x < w; x++) {
                const idx = y * w + x;
                let finalV;
                if (binarize) {
                    finalV = stretched[idx] < 165 ? 0 : 255;
                } else {
                    const xm = x > 0 ? x - 1 : 0;
                    const xp = x < w - 1 ? x + 1 : w - 1;
                    const sharp = 3 * stretched[idx]
                        - 0.5 * (stretched[ym * w + x] + stretched[yp * w + x] + stretched[y * w + xm] + stretched[y * w + xp]);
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

    async function runOcrOnCurrentImage() {
        if (!currentImageEl) return;

        setOcrProgress(true, 'Βελτίωση εικόνας δελτίου...', 12);
        const statusMap = {
            'loading tesseract core': 'Φόρτωση μηχανής OCR...',
            'initializing tesseract': 'Αρχικοποίηση αναγνώρισης...',
            'loading language traineddata': 'Φόρτωση ελληνικού λεξικού...',
            'initializing api': 'Προετοιμασία ελληνικών...',
            'recognizing text': 'Ανάγνωση ελληνικών υλικών & ποσοτήτων...'
        };

        try {
            const canvas1 = preprocessImageForOcr(currentImageEl, currentRotation, false);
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

            // Second-pass adaptive B&W fallback if first pass extracted < 1 item
            if (parsed.length === 0) {
                setOcrProgress(true, 'Δεύτερο πέρασμα υψηλής αντίθεσης...', 65);
                const canvas2 = preprocessImageForOcr(currentImageEl, currentRotation, true);
                const res2 = await worker.recognize(canvas2);
                const parsed2 = parseGreekDeliveryNote(res2.data);
                if (parsed2.length > parsed.length) {
                    res = res2;
                    parsed = parsed2;
                }
            }

            const rawBox = document.getElementById('dnRawOcrText');
            if (rawBox) {
                rawBox.value = (res && res.data && res.data.text) ? res.data.text.trim() : '';
            }

            currentItems = parsed.length > 0 ? parsed : [{
                name: '',
                quantity: 1,
                unit: 'τεμ',
                unit_price: 1.00,
                catalog_material_id: null
            }];

            renderItemsTable();
            await refreshTasksForSelectedDate();
            setOcrProgress(false);
            setStep(2);

            const warnEl = document.getElementById('dnParseHint');
            if (warnEl) {
                if (parsed.length === 0) {
                    warnEl.className = 'alert alert-warning py-2 small mb-3';
                    warnEl.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i>Δεν εντοπίστηκαν αυτόματα γραμμές υλικών. Δοκιμάστε <strong>Περιστροφή 90°</strong> αν η φωτό είναι πλάγια, ή προσθέστε/ελέγξτε τα υλικά παρακάτω (δείτε και το «Ακατέργαστο κείμενο OCR»).';
                } else {
                    warnEl.className = 'alert alert-success py-2 small mb-3';
                    warnEl.innerHTML = '<i class="fas fa-check-circle me-1"></i>Εντοπίστηκαν <strong>' + parsed.length + '</strong> υλικά με προεπιλεγμένη τιμή <strong>1,00 €</strong>. Ελέγξτε αν χρειάζεται κάποια διόρθωση και επιλέξτε ημέρα.';
                }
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
            const rawBox = document.getElementById('dnRawOcrText');
            if (rawBox) rawBox.value = res.text;

            currentItems = parsed.length > 0 ? parsed : [{
                name: '', quantity: 1, unit: 'τεμ', unit_price: 1.00, catalog_material_id: null
            }];
            renderItemsTable();
            await refreshTasksForSelectedDate();
            setOcrProgress(false);
            setStep(2);

            const warnEl = document.getElementById('dnParseHint');
            if (warnEl) {
                warnEl.className = parsed.length > 0 ? 'alert alert-success py-2 small mb-3' : 'alert alert-warning py-2 small mb-3';
                warnEl.innerHTML = parsed.length > 0
                    ? '<i class="fas fa-check-circle me-1"></i>Εντοπίστηκαν <strong>' + parsed.length + '</strong> υλικά από το PDF με τιμή <strong>1,00 €</strong>.'
                    : '<i class="fas fa-exclamation-triangle me-1"></i>Δεν εντοπίστηκαν αυτόματα γραμμές υλικών. Ελέγξτε το κείμενο OCR ή προσθέστε χειροκίνητα.';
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
        const reader = new FileReader();
        reader.onload = e => {
            const img = new Image();
            img.onload = () => {
                currentImageEl = img;
                currentRotation = 0;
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
                <td class="position-relative">
                    <input type="text" class="form-control form-control-sm dn-item-name"
                           data-idx="${idx}" value="${escapeHtml(item.name)}"
                           placeholder="Όνομα υλικού..." required>
                    <div class="dn-ac-dropdown shadow-sm" style="display:none;position:absolute;left:0;right:0;top:100%;z-index:1060;background:#fff;border:1px solid #cbd5e1;border-radius:0 0 6px 6px;max-height:200px;overflow-y:auto;"></div>
                </td>
                <td style="width:95px;">
                    <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end dn-item-qty"
                           data-idx="${idx}" value="${item.quantity}">
                </td>
                <td style="width:125px;">
                    <select class="form-select form-select-sm dn-item-unit" data-idx="${idx}">
                        ${buildUnitOptionsHtml(item.unit || 'τεμ')}
                    </select>
                </td>
                <td style="width:90px;">
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end dn-item-price"
                           data-idx="${idx}" value="${Number(item.unit_price ?? 1).toFixed(2)}">
                </td>
                <td style="width:42px;" class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger dn-remove-row" data-idx="${idx}" title="Αφαίρεση">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            tbody.appendChild(tr);

            // Wire autocomplete & live state sync
            const nameInput = tr.querySelector('.dn-item-name');
            const acBox = tr.querySelector('.dn-ac-dropdown');
            wireRowAutocomplete(nameInput, acBox, idx);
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
                                // Keep 1.00€ price per user requirement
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

    async function refreshTasksForSelectedDate() {
        if (!currentConfig) return;
        const dateEl = document.getElementById('dnTaskDate');
        const targetBox = document.getElementById('dnDayTaskPicker');
        if (!dateEl || !targetBox) return;

        const dateVal = dateEl.value;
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

        const taskDate = document.getElementById('dnTaskDate')?.value;
        if (!taskDate) {
            alert('Παρακαλώ επιλέξτε ημερομηνία (μέρα).');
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
        currentRotation = 0;
        currentItems = [];
        setOcrProgress(false);
        const fileInp = document.getElementById('dnCameraInput');
        const fileUpload = document.getElementById('dnFileInput');
        const previewBox = document.getElementById('dnImagePreviewBox');
        if (fileInp) fileInp.value = '';
        if (fileUpload) fileUpload.value = '';
        if (previewBox) previewBox.classList.add('d-none');
        setStep(1);
    }

    async function startLiveWebcam() {
        const container = document.getElementById('dnWebcamContainer');
        const video = document.getElementById('dnWebcamVideo');
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !video) {
            // Fallback to native camera file picker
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
            // Fallback seamlessly to native camera/file picker if webcam permission blocked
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
            currentRotation = 0;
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
            runOcrOnCurrentImage();
        });
        document.getElementById('dnRotateStep2Btn')?.addEventListener('click', () => {
            if (!currentImageEl) return;
            currentRotation = (currentRotation + 90) % 360;
            runOcrOnCurrentImage();
        });

        document.getElementById('dnAddRowBtn')?.addEventListener('click', () => {
            currentItems.push({ name: '', quantity: 1, unit: 'τεμ', unit_price: 1.00, catalog_material_id: null });
            renderItemsTable();
        });

        document.getElementById('dnTaskDate')?.addEventListener('change', refreshTasksForSelectedDate);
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
