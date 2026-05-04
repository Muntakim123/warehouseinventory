-- ============================================================
-- ShadowGlow App — Database Migration
-- phpMyAdmin বা cPanel এ এই SQL run করুন
-- ============================================================

-- 1. asm_visits এ is_manual column যোগ করুন
ALTER TABLE `asm_visits`
  ADD COLUMN `is_manual` TINYINT(1) DEFAULT 0 AFTER `created_at`;

-- 2. asm_visits এ time_out NULL থাকার জন্য নিশ্চিত করুন
ALTER TABLE `asm_visits`
  MODIFY `time_out` DATETIME DEFAULT NULL;

-- 3. bp_attendance এ time_out column যোগ করুন (যদি না থাকে)
ALTER TABLE `bp_attendance`
  ADD COLUMN IF NOT EXISTS `time_out` DATETIME DEFAULT NULL;

-- সব ঠিক আছে কিনা দেখুন:
-- DESCRIBE asm_visits;
-- DESCRIBE bp_attendance;
