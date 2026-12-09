# 研发产品卓越层 · 产物摘要（v3.70.0）

> 用途：发布前核对产物完整性。SHA-256 以 2026-12-08 03:01 CST 工作区为准；代码不变时摘要稳定，manifest 单独校验。

| 文件 | SHA-256 |
|---|---|
| `app/Router.php` | `80e12a9d33f35ab5c94ec76dd8efa6145fdd97083dddcc1089e47a2b081da9f0` |
| `app/Data/RndExcellenceEngine.php` | `041099ae6b8ce32d842f2f92dccd37f8f83cc4506bbb55624defb05be5d51a79` |
| `app/Data/RndExcellencePageData.php` | `fe7bbb6a5c7f1cbb60319e58535b554e10cc1dc89463fbfd1eae28380e39f8cd` |
| `app/Repository/PdoRndExcellenceRepository.php` | `75455fb9b536c379eeef8a5bb61d1583dd05d2918963f9fc3d5206fb15e881c5` |
| `database/131_rnd_excellence.sql` | `e79b9c4bdca4d09081c8f1bb9f89a5d95097472b0597bb94d5b3527bd49454df` |
| `database/132_rnd_program_project_unique.sql` | `c26245f4c807727fa91b103614e6aabb7258cc18bd03da1955db43065fc56e15` |
| `bin/rnd-excellence-upgrade-dri.php` | `d72bc35a49a0dfdb8f32eda778ceae46f8de6d1b0fba781e57a630a72293aecf` |
| `bin/rnd-excellence-healthcheck.php` | `56c0f14bd43e7036865c69acb84db2f562ac689bb0ecd455bf2494e75c8cfc20` |

## 校验

```powershell
Get-FileHash material/platform/app/Router.php -Algorithm SHA256
Get-FileHash material/platform/manifest.json -Algorithm SHA256
```

> 说明：`manifest.json` 由 `bin/snapshot.php` 生成，其哈希随文档变更而变，故不列入本表；`rnd-excellence-release-readiness.php` 对 8 个关键文件前缀做门禁。
