<?php

require_once __DIR__ . '/MaterialUnits.php';
require_once __DIR__ . '/Database.php';

/**
 * Shared helper for task_materials product_code schema safety and smart project material aggregation.
 * Merges quantities across delivery notes & tasks when items share product_code, catalog ID, or normalized Greek/Latin name.
 */
class MaterialAggregator
{
    private static $columnVerified = false;

    /**
     * Ensure task_materials.product_code exists (idempotent runtime guard so updates never hit missing-column errors).
     */
    public static function ensureProductCodeColumn($db = null): bool
    {
        if (self::$columnVerified) {
            return true;
        }

        try {
            $ownDb = $db;
            if (!$ownDb) {
                $database = new Database();
                $ownDb = $database->connect();
            }

            if ($ownDb instanceof PDO) {
                $stmt = $ownDb->query("SHOW COLUMNS FROM task_materials LIKE 'product_code'");
                $exists = (bool)$stmt->fetch(PDO::FETCH_ASSOC);
                if (!$exists) {
                    $ownDb->exec("ALTER TABLE task_materials ADD COLUMN product_code VARCHAR(80) NULL DEFAULT NULL AFTER catalog_material_id, ADD INDEX idx_tm_product_code (product_code)");
                }
                self::$columnVerified = true;
                return true;
            }
        } catch (Exception $e) {
            error_log('MaterialAggregator::ensureProductCodeColumn - Error: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Normalize a supplier product code for reliable grouping/matching.
     */
    public static function normalizeCode(?string $code): string
    {
        $clean = trim((string)$code);
        if ($clean === '') {
            return '';
        }
        $clean = preg_replace('/\s+/u', '', mb_strtoupper($clean, 'UTF-8'));
        return trim((string)$clean, " \t\n\r\0\x0B.:;-");
    }

    /**
     * Normalize a Greek/Latin material name into a canonical comparison key:
     * strips accents, unifies comma/dot decimals, folds Greek/Latin homoglyphs (N=Ν, Y=Υ, M=Μ, etc.),
     * and collapses punctuation/extra spaces.
     */
    public static function normalizeNameKey(?string $name): string
    {
        $s = mb_strtolower(trim((string)$name), 'UTF-8');
        if ($s === '') {
            return '';
        }

        // Remove Greek tonos/dialytika
        $accents = [
            'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι',
            'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ',
        ];
        $s = strtr($s, $accents);

        // Unify decimal comma between digits: 3x2,5 -> 3x2.5
        $s = preg_replace('/(\d),(\d)/u', '$1.$2', $s);

        // Fold visually identical Greek letters into Latin equivalents so mixed OCR/AI "ΝΥΜ" === "NYM" and "3χ2.5" === "3x2.5"
        $homoglyphs = [
            'α' => 'a', 'β' => 'b', 'ε' => 'e', 'ζ' => 'z', 'η' => 'h',
            'ι' => 'i', 'κ' => 'k', 'μ' => 'm', 'ν' => 'n', 'ο' => 'o',
            'ρ' => 'p', 'τ' => 't', 'υ' => 'y', 'χ' => 'x',
        ];
        $s = strtr($s, $homoglyphs);

        // Collapse formatting punctuation (keep dots between numbers) and repeated whitespace
        $s = preg_replace('/[^\p{L}\p{N}.]+/u', ' ', $s);
        $s = preg_replace('/(?<!\d)\.|\.(?!\d)/u', ' ', (string)$s);
        $s = preg_replace('/\s+/u', ' ', trim((string)$s));

        return (string)$s;
    }

    /**
     * Aggregate raw task_materials rows into unique project summary lines, summing quantities
     * across identical product_code + unit, catalog_material_id + unit, or normalized name + unit.
     */
    public static function aggregateSummary(array $rows): array
    {
        if (empty($rows)) {
            return [];
        }

        // Pass 1: Build unambiguous lookup maps from (nameKey|unit) and (catalogId|unit) -> coded group key
        $nameToCodes = [];
        $catToCodes = [];

        foreach ($rows as $row) {
            $normCode = self::normalizeCode($row['product_code'] ?? '');
            if ($normCode === '') {
                continue;
            }
            $normUnit = MaterialUnits::normalize((string)($row['unit'] ?? $row['unit_type'] ?? 'τεμ'), 'τεμ');
            $codeKey = 'code:' . $normCode . '|' . $normUnit;

            $nameKey = self::normalizeNameKey($row['name'] ?? '') . '|' . $normUnit;
            if ($nameKey !== '|' . $normUnit) {
                $nameToCodes[$nameKey][$codeKey] = true;
            }

            $catId = (int)($row['catalog_material_id'] ?? 0);
            if ($catId > 0) {
                $catKey = $catId . '|' . $normUnit;
                $catToCodes[$catKey][$codeKey] = true;
            }
        }

        $uniqueNameToCode = [];
        foreach ($nameToCodes as $nk => $codes) {
            if (count($codes) === 1) {
                $uniqueNameToCode[$nk] = array_key_first($codes);
            }
        }

        $uniqueCatToCode = [];
        foreach ($catToCodes as $ck => $codes) {
            if (count($codes) === 1) {
                $uniqueCatToCode[$ck] = array_key_first($codes);
            }
        }

        // Pass 2: Aggregate quantities and totals
        $groups = [];
        foreach ($rows as $row) {
            $rawName = trim((string)($row['name'] ?? ''));
            if ($rawName === '') {
                continue;
            }

            $rawCode = trim((string)($row['product_code'] ?? ''));
            $normCode = self::normalizeCode($rawCode);
            $normUnit = MaterialUnits::normalize((string)($row['unit'] ?? $row['unit_type'] ?? 'τεμ'), 'τεμ');
            $nameOnlyKey = self::normalizeNameKey($rawName);
            $nameUnitKey = $nameOnlyKey . '|' . $normUnit;
            $catId = (int)($row['catalog_material_id'] ?? 0);
            $catUnitKey = $catId . '|' . $normUnit;

            if ($normCode !== '') {
                $groupKey = 'code:' . $normCode . '|' . $normUnit;
            } elseif ($catId > 0 && isset($uniqueCatToCode[$catUnitKey])) {
                $groupKey = $uniqueCatToCode[$catUnitKey];
            } elseif (isset($uniqueNameToCode[$nameUnitKey])) {
                $groupKey = $uniqueNameToCode[$nameUnitKey];
            } elseif ($catId > 0) {
                $groupKey = 'cat:' . $catUnitKey;
            } else {
                $groupKey = 'name:' . $nameUnitKey;
            }

            $qty = (float)($row['quantity'] ?? 0);
            $unitPrice = (float)($row['unit_price'] ?? 0);
            $subtotal = isset($row['subtotal']) && is_numeric($row['subtotal'])
                ? (float)$row['subtotal']
                : ($qty * $unitPrice);

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'product_code' => $rawCode,
                    'name' => $rawName,
                    'unit' => $normUnit,
                    'total_quantity' => 0.0,
                    'total_value' => 0.0,
                    'avg_price' => 0.0,
                    'category' => trim((string)($row['category'] ?? '')) ?: null,
                    'catalog_material_id' => $catId > 0 ? $catId : null,
                    'occurrences' => 0,
                    '_sort_key' => $nameOnlyKey,
                ];
            }

            $groups[$groupKey]['total_quantity'] += $qty;
            $groups[$groupKey]['total_value'] += $subtotal;
            $groups[$groupKey]['occurrences']++;

            // Keep richest display metadata across merged occurrences
            if ($groups[$groupKey]['product_code'] === '' && $rawCode !== '') {
                $groups[$groupKey]['product_code'] = $rawCode;
            }
            if (empty($groups[$groupKey]['category']) && !empty($row['category'])) {
                $groups[$groupKey]['category'] = trim((string)$row['category']);
            }
            if (empty($groups[$groupKey]['catalog_material_id']) && $catId > 0) {
                $groups[$groupKey]['catalog_material_id'] = $catId;
            }
            if (mb_strlen($rawName, 'UTF-8') > mb_strlen($groups[$groupKey]['name'], 'UTF-8')) {
                $groups[$groupKey]['name'] = $rawName;
            }
        }

        $result = [];
        foreach ($groups as $g) {
            $g['total_quantity'] = round($g['total_quantity'], 3);
            $g['total_value'] = round($g['total_value'], 2);
            $g['avg_price'] = $g['total_quantity'] > 0
                ? round($g['total_value'] / $g['total_quantity'], 4)
                : 0.0;
            unset($g['_sort_key']);
            $result[] = $g;
        }

        usort($result, function (array $a, array $b): int {
            return strcmp(self::normalizeNameKey($a['name']), self::normalizeNameKey($b['name']));
        });

        return $result;
    }

    /**
     * Align an incoming material line with an existing project material by product_code or normalized name
     * so repeated receipts keep consistent naming, code, and catalog links.
     */
    public static function resolveAgainstProjectHistory(array $existingProjectRows, array $incoming): array
    {
        $inCode = trim((string)($incoming['product_code'] ?? ''));
        $normInCode = self::normalizeCode($inCode);
        $inName = trim((string)($incoming['name'] ?? ''));
        $normInName = self::normalizeNameKey($inName);
        $inUnit = MaterialUnits::normalize((string)($incoming['unit'] ?? 'τεμ'), 'τεμ');

        $matched = false;
        foreach ($existingProjectRows as $row) {
            $rowUnit = MaterialUnits::normalize((string)($row['unit'] ?? 'τεμ'), 'τεμ');
            if ($rowUnit !== $inUnit) {
                continue;
            }
            $rowCode = self::normalizeCode($row['product_code'] ?? '');
            if ($normInCode !== '' && $rowCode !== '' && $normInCode === $rowCode) {
                if (empty($incoming['catalog_material_id']) && !empty($row['catalog_material_id'])) {
                    $incoming['catalog_material_id'] = (int)$row['catalog_material_id'];
                }
                $matched = true;
            }
        }
        if ($matched) {
            return $incoming;
        }

        $nameMatched = false;
        foreach ($existingProjectRows as $row) {
            $rowUnit = MaterialUnits::normalize((string)($row['unit'] ?? 'τεμ'), 'τεμ');
            if ($rowUnit !== $inUnit) {
                continue;
            }
            $rowNameKey = self::normalizeNameKey($row['name'] ?? '');
            if ($normInName !== '' && $rowNameKey !== '' && $normInName === $rowNameKey) {
                if (!$nameMatched) {
                    $incoming['name'] = trim((string)$row['name']);
                    $nameMatched = true;
                }
                if (trim((string)($incoming['product_code'] ?? '')) === '' && !empty($row['product_code'])) {
                    $incoming['product_code'] = trim((string)$row['product_code']);
                }
                if (empty($incoming['catalog_material_id']) && !empty($row['catalog_material_id'])) {
                    $incoming['catalog_material_id'] = (int)$row['catalog_material_id'];
                }
            }
        }

        return $incoming;
    }
}
