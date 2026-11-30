-- Migration: Add payment_terms column to quotes table
-- Date: 2026-11-30
-- Description: Adds editable payment_terms field to quotes with default '30 ημέρες πίστωση'

ALTER TABLE `quotes`
    ADD COLUMN `payment_terms` VARCHAR(255) DEFAULT '30 ημέρες πίστωση' AFTER `terms_conditions`;
