# 任务计划管理系统研究与设计

## 研究结论

参考：

- [ONES/Jira/Azure DevOps 关键路径治理对比](https://ones.cn/blog/tools-guides/engineering-management-tools-48#%E8%BD%BB%E9%87%8F%E5%B7%A5%E5%85%B7%E5%A6%82Tower%E6%88%96ClickUp%E8%83%BD%E8%A7%A3%E5%86%B3%E5%85%B3%E9%94%AE%E8%B7%AF%E5%BE%84%E9%97%AE%E9%A2%98%E5%90%97%EF%BC%9F)：WBS 拆分、FS/SS/FF/SF 依赖、关键路径自动识别。
- [任务接收与排期方法](https://docs.pingcode.com/academy/u54j5oje032nsc4kobcjwp26)：统一入口、结构化模板、RICE/WSJF、SLA、度量闭环。
- [任务依赖与工作流](https://zenodo.org/records/19631717)：依赖跟踪、阻塞、跨团队协调。
- [InLoox](https://marketplace.microsoft.com/tr-tr/product/web-apps/inloox1594652125872.inlooxcloudsaas?tab=Overview)：任务、里程碑、资源与组合视图。

核心：

```text
统一入口 + 结构化任务
优先级（影响力 × 紧急度 / 成本）
WBS 父子任务
依赖 DAG + 循环拒绝
关键路径
阻塞识别
状态/进度/活动日志
按角色/企业隔离
```

## 系统设计

### 数据

```text
sc_task              任务主表
sc_task_dependency   依赖边
sc_task_log          活动日志
```

### 角色

```text
buyer / seller / merchant / enterprise / platform
```

### 状态

```text
todo → doing → review → done
         ↘ blocked / cancelled
```

### 规划能力

- RICE/WSJF 风格优先级评分
- 拓扑排序 + 循环依赖拒绝
- 依赖 DAG
- 关键路径（基于预估工时）
- 阻塞任务识别
- 活动日志

### 页面

```text
/tasks
```

- 新建任务
- 按角色/状态筛选
- 优先级排序
- 完成/重开
- 汇总 KPI

## 边界

- 当前为单页任务中心；甘特图/资源容量/日历视图后续接入。
- 依赖关系通过仓储写入，UI 目前展示列表，后续可视化。
- 不执行数据库删除。

测试：`tests/task-management.php` 13 PASS。
