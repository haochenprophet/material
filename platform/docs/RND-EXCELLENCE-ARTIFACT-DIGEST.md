# 研发产品卓越层 · 产物摘要（v3.72.0）

> 用途：发布前核对产物完整性。SHA-256 以 2026-12-08 03:01 CST 工作区为准；代码不变时摘要稳定，manifest 单独校验。

| 文件 | SHA-256 |
|---|---|
| `app/Router.php` | `b8a9362891a96f22798e9eb649584447761a1ca8b6b01539d3a4ffe15e32c75e` |
| `app/Data/RndExcellenceEngine.php` | `92efb9842db380c3640549d6c507f78d8c1090b8b251dc0a97903d2224de2b38` |
| `app/Data/RndExcellencePageData.php` | `fe7bbb6a5c7f1cbb60319e58535b554e10cc1dc89463fbfd1eae28380e39f8cd` |
| `app/Repository/PdoRndExcellenceRepository.php` | `75455fb9b536c379eeef8a5bb61d1583dd05d2918963f9fc3d5206fb15e881c5` |
| `database/131_rnd_excellence.sql` | `e79b9c4bdca4d09081c8f1bb9f89a5d95097472b0597bb94d5b3527bd49454df` |
| `database/132_rnd_program_project_unique.sql` | `c26245f4c807727fa91b103614e6aabb7258cc18bd03da1955db43065fc56e15` |
| `bin/rnd-excellence-upgrade-dri.php` | `d72bc35a49a0dfdb8f32eda778ceae46f8de6d1b0fba781e57a630a72293aecf` |
| `bin/rnd-excellence-healthcheck.php` | `88799b8c6f841ccffb3476ecbaf15be3151c747bb0b088a080a7501610595728` |

## 校验

```powershell
Get-FileHash material/platform/app/Router.php -Algorithm SHA256
Get-FileHash material/platform/manifest.json -Algorithm SHA256
```

> 说明：`manifest.json` 由 `bin/snapshot.php` 生成，其哈希随文档变更而变，故不列入本表；`rnd-excellence-release-readiness.php` 对 8 个关键文件前缀做门禁。
