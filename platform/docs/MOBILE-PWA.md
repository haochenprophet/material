# 移动端与 PWA（AUT-184）

## 已实现

- 响应式布局、底部导航、移动端侧栏开关已有；
- `manifest.webmanifest`；
- 主题色/图标/apple-touch-icon；
- Service Worker 离线 shell；
- PWA 注册脚本；
- `viewport-fit=cover` 适配刘海屏。

## 资源

```text
/manifest.webmanifest
/sw.js
/assets/img/app-icon.svg
/assets/js/pwa.js
```

## 验证

```text
/manifest.webmanifest → 200
/sw.js                → 200
/assets/img/app-icon.svg → 200
/assets/js/pwa.js     → 200
```

## 边界

- SVG 图标，部分旧浏览器安装提示可能不完整；
- Service Worker 仅缓存 shell，不缓存交易/隐私页面；
- 未接推送通知。
