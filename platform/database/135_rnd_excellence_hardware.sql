-- 135 R&D excellence hardware gate payload
-- 仅新增列（additive）：ALTER TABLE ... ADD COLUMN；不含删除/修改既有数据。
-- 旧库也可用 bin/rnd-excellence-upgrade-dri.php 幂等补列。

ALTER TABLE sc_rnd_excellence_assessment ADD COLUMN hardware_json TEXT NOT NULL DEFAULT ('');
