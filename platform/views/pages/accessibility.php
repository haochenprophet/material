<?php
declare(strict_types=1);
echo CuiBreadcrumb::render([['label'=>'首页','href'=>'/'],['label'=>'无障碍声明']]);
echo CuiPageHeader::render(['title'=>'无障碍声明','subtitle'=>'让买家、卖家、商家、企业、供应商都能用键盘、读屏和高对比度完成关键操作。','actions'=>[CuiButton::render(['label'=>'返回首页','href'=>'/'])]]);
echo '<section class="service-panel"><div class="section-head"><h3>支持范围</h3><span>WCAG 2.1 AA 目标</span></div><div class="grid3"><div class="mini"><b>键盘</b><span>Tab/Enter/Esc 可完成主要流程</span></div><div class="mini"><b>读屏</b><span>语义化标题、表单、表格与 aria 标注</span></div><div class="mini"><b>视觉</b><span>高对比、焦点环、减少动态效果</span></div></div></section>';
echo '<section class="service-panel"><div class="section-head"><h3>已做优化</h3><span>持续改进</span></div><ul><li>跳过导航链接（跳到主内容）</li><li>每页单一 h1 与语义化标题层级</li><li>表单 label/aria-label 与错误提示</li><li>表格表头、空状态、徽章文本</li><li>键盘焦点可见，移动端底部导航</li><li>支持 prefers-reduced-motion 与高对比模式</li><li>图片 alt、视频 controls、图标 aria-hidden</li></ul></section>';
echo '<section class="service-panel"><div class="section-head"><h3>反馈</h3><span>无障碍问题</span></div><p>遇到读屏、键盘、对比度或缩放问题，请通过<a href="'.Cui::url('/support').'">客户服务</a>提交工单，我们会跟踪修复。</p></section>';
