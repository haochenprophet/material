<?php
declare(strict_types=1);

/** Curated emoji catalog for B2B material comments; grouped, searchable and unique. */
final class EmojiCatalog
{
    /** @return array<string,array{label:string,icon:string,items:array<int,array{emoji:string,label:string,keywords:string}>}> */
    public static function categories(): array
    {
        return [
            'common' => ['label' => '常用', 'icon' => '⭐', 'items' => [
                self::item('👍', '赞', '支持 赞同 好'),
                self::item('❤️', '喜欢', '爱心 喜欢'),
                self::item('😂', '笑哭', '笑脸 开心'),
                self::item('🔥', '热度', '热门 火爆'),
                self::item('🎉', '庆祝', '恭喜 完成'),
                self::item('🤝', '握手', '合作 成交'),
                self::item('👏', '鼓掌', '厉害 优秀'),
                self::item('💯', '满分', '完美 一百分'),
                self::item('✅', '通过', '正确 合格'),
                self::item('🙏', '感谢', '谢谢 拜托'),
                self::item('😊', '微笑', '友好 满意'),
                self::item('🤔', '思考', '疑问 考虑'),
            ]],
            'emotion' => ['label' => '情绪', 'icon' => '😊', 'items' => [
                self::item('😀', '开心', '高兴 愉快'), self::item('😃', '兴奋', '开心'),
                self::item('😄', '大笑', '高兴'), self::item('😁', '露齿笑', '开心'),
                self::item('😆', '眯眼笑', '欢乐'), self::item('😅', '冷汗笑', '尴尬 还好'),
                self::item('🤣', '笑翻', '好笑'), self::item('😇', '天使', '无辜'),
                self::item('😉', '眨眼', '暗示'), self::item('😍', '喜爱', '喜欢'),
                self::item('🥰', '喜欢', '暖心 爱'), self::item('😘', '飞吻', '感谢'),
                self::item('😎', '酷', '自信'), self::item('🤩', '惊喜', '惊艳'),
                self::item('🥳', '派对', '庆祝'), self::item('😢', '难过', '遗憾'),
                self::item('😭', '大哭', '崩溃 难受'), self::item('😤', '生气', '不满'),
                self::item('😱', '震惊', '意外'), self::item('😴', '困', '等待'),
            ]],
            'trade' => ['label' => '交易', 'icon' => '💰', 'items' => [
                self::item('💰', '预算', '价格 钱'), self::item('💵', '现金', '付款 金额'),
                self::item('💳', '支付', '刷卡 结算'), self::item('🧾', '票据', '发票 对账'),
                self::item('🛒', '采购', '下单 购物车'), self::item('🛍️', '成交', '购买'),
                self::item('📈', '上涨', '涨价 增长'), self::item('📉', '下降', '降价 成本'),
                self::item('🏷️', '报价', '价格 标签'), self::item('💎', '优质', '高价值'),
                self::item('📋', '清单', '订单 列表'), self::item('⏰', '交期', '时间 提醒'),
                self::item('🚀', '提速', '快速 交付'), self::item('🎯', '目标', '精准 达成'),
                self::item('🧮', '核算', '计算 成本'), self::item('⚖️', '比价', '权衡 公平'),
            ]],
            'logistics' => ['label' => '物流', 'icon' => '🚚', 'items' => [
                self::item('🚚', '货车', '物流 配送'), self::item('🚛', '运输', '大货 干线'),
                self::item('✈️', '空运', '航空 加急'), self::item('🚢', '海运', '船运 跨境'),
                self::item('📦', '包裹', '到货 箱子'), self::item('📍', '位置', '地点 轨迹'),
                self::item('🗺️', '路线', '运输 地图'), self::item('⏱️', '时效', '速度 时长'),
                self::item('📅', '日期', '排期 交期'), self::item('🏭', '工厂', '生产 产地'),
                self::item('🏬', '仓库', '仓储 库存'), self::item('📬', '送达', '收货'),
                self::item('🔄', '退换', '售后 返修'), self::item('🛫', '起飞', '发运'),
            ]],
            'quality' => ['label' => '质量/技术', 'icon' => '🔧', 'items' => [
                self::item('🔧', '维修', '工具 售后'), self::item('🔩', '规格', '螺丝 结构'),
                self::item('⚙️', '参数', '设置 工艺'), self::item('🧰', '工具', '维修 配套'),
                self::item('🧪', '检测', '测试 实验'), self::item('🔬', '质检', '放大 分析'),
                self::item('🖥️', '设备', '电脑 工控'), self::item('💻', '软件', '电脑 开发'),
                self::item('📱', '移动', '手机 设备'), self::item('🔌', '接口', '连接 电源'),
                self::item('🔋', '电池', '供电 续航'), self::item('⚡', '电气', '电源 快速'),
                self::item('🛠️', '工艺', '制造 维修'), self::item('📐', '尺寸', '规格 设计'),
                self::item('📏', '测量', '精度 尺寸'), self::item('🧲', '磁性', '吸附 材料'),
                self::item('📊', '数据', '报表 指标'), self::item('📌', '固定', '重点 标注'),
            ]],
            'communication' => ['label' => '沟通', 'icon' => '💬', 'items' => [
                self::item('👋', '你好', '打招呼 再见'), self::item('🙌', '同意', '支持 成功'),
                self::item('🙏', '感谢', '谢谢 请'), self::item('💬', '沟通', '消息 讨论'),
                self::item('💭', '想法', '思考 建议'), self::item('📣', '通知', '公告 广播'),
                self::item('🔔', '提醒', '通知 消息'), self::item('📝', '记录', '笔记 备注'),
                self::item('📎', '附件', '文件 链接'), self::item('❓', '疑问', '问题 请教'),
                self::item('❗', '重要', '注意 紧急'), self::item('💡', '建议', '想法 方案'),
                self::item('👀', '关注', '查看 观察'), self::item('🗣️', '沟通', '交流 发言'),
            ]],
            'office' => ['label' => '办公/B2B', 'icon' => '🏢', 'items' => [
                self::item('🏢', '企业', '公司 办公'), self::item('🏭', '制造', '工厂 生产'),
                self::item('🧑‍💼', '采购', '职业 商务'), self::item('👩‍💼', '商务', '职业 女性'),
                self::item('📄', '合同', '文件 资料'), self::item('📑', '文档', '资料 页面'),
                self::item('🗂️', '归档', '文件 整理'), self::item('📁', '文件夹', '资料 目录'),
                self::item('🗓️', '日程', '会议 计划'), self::item('⏳', '等待', '流程 时间'),
                self::item('💼', '商务', '工作 合同'), self::item('🖊️', '签署', '签字 合同'),
                self::item('🔍', '搜索', '查找 审核'), self::item('🧭', '方向', '规划 导航'),
                self::item('🤖', '自动化', '系统 智能'), self::item('🏆', '优秀', '奖励 第一'),
            ]],
            'nature' => ['label' => '自然/其他', 'icon' => '🌿', 'items' => [
                self::item('☀️', '阳光', '天气 白天'), self::item('🌙', '夜晚', '月亮 晚安'),
                self::item('⭐', '收藏', '星标 重要'), self::item('✨', '亮点', '闪光 优秀'),
                self::item('🍀', '好运', '幸运 顺利'), self::item('🌱', '成长', '绿色 发展'),
                self::item('🌊', '波动', '市场 趋势'), self::item('❄️', '冷藏', '低温 冷链'),
                self::item('🎁', '福利', '礼物 优惠'), self::item('🎈', '活动', '庆祝 发布'),
                self::item('🍵', '休息', '茶 放松'), self::item('☕', '咖啡', '提神 办公'),
                self::item('🥂', '合作', '庆祝 成功'), self::item('🌈', '多样', '希望 美好'),
            ]],
            'people' => ['label' => '人物/手势', 'icon' => '👋', 'items' => [
                self::item('👌', '好的', '同意 可以'), self::item('✌️', '胜利', '成功 加油'),
                self::item('🤞', '期待', '希望 好运'), self::item('🤟', '爱你', '感谢 支持'),
                self::item('🤘', '摇滚', '酷 加油'), self::item('🤙', '联系', '电话 沟通'),
                self::item('👈', '指向左', '那边 注意'), self::item('👉', '指向右', '那边 注意'),
                self::item('👆', '向上', '上面 重点'), self::item('👇', '向下', '下面 细节'),
                self::item('☝️', '第一', '重点 注意'), self::item('✋', '举手', '停止 提问'),
                self::item('🖐️', '五', '数量 手势'), self::item('🖖', '顺利', '祝福 成功'),
                self::item('🙋', '我来', '报名 提问'), self::item('🙋‍♂️', '我来', '报名 提问'),
                self::item('🙋‍♀️', '我来', '报名 提问'), self::item('🤷', '不知道', '疑问 无奈'),
                self::item('🤦', '无语', '失误 尴尬'), self::item('🧑‍🔧', '工程师', '技术 维修'),
                self::item('👷', '施工', '工程 现场'), self::item('👩‍🔧', '女工程师', '技术 维修'),
                self::item('💪', '加油', '实力 支持'), self::item('🫶', '比心', '感谢 喜欢'),
            ]],
            'food' => ['label' => '食物/饮品', 'icon' => '🍎', 'items' => [
                self::item('🍎', '苹果', '水果 健康'), self::item('🍊', '橘子', '水果 新鲜'),
                self::item('🍋', '柠檬', '酸 水果'), self::item('🍇', '葡萄', '水果 新鲜'),
                self::item('🍉', '西瓜', '水果 夏天'), self::item('🍓', '草莓', '水果 甜'),
                self::item('🍒', '樱桃', '水果 珍贵'), self::item('🥝', '猕猴桃', '水果 健康'),
                self::item('🍅', '番茄', '蔬菜 新鲜'), self::item('🥑', '牛油果', '健康 食材'),
                self::item('🥦', '西兰花', '蔬菜 健康'), self::item('🍞', '面包', '食品 早餐'),
                self::item('🧀', '奶酪', '食品 西餐'), self::item('🍕', '披萨', '团建 加班'),
                self::item('🍔', '汉堡', '快餐 加班'), self::item('🍟', '薯条', '快餐 零食'),
                self::item('🍰', '蛋糕', '庆祝 生日'), self::item('🍫', '巧克力', '礼物 甜'),
                self::item('🍿', '爆米花', '娱乐 等待'), self::item('🥤', '饮料', '休息 饮品'),
            ]],
            'activity' => ['label' => '活动/娱乐', 'icon' => '⚽', 'items' => [
                self::item('⚽', '足球', '运动 活动'), self::item('🏀', '篮球', '运动 团建'),
                self::item('🎾', '网球', '运动 活动'), self::item('🏓', '乒乓球', '运动 国球'),
                self::item('🏸', '羽毛球', '运动 活动'), self::item('🎳', '保龄球', '团建 娱乐'),
                self::item('🎮', '游戏', '娱乐 休息'), self::item('🎲', '随机', '概率 选择'),
                self::item('🎵', '音乐', '放松 背景'), self::item('🎶', '旋律', '音乐 节奏'),
                self::item('🎤', '演讲', '会议 发言'), self::item('🎧', '耳机', '专注 客服'),
                self::item('🎬', '视频', '拍摄 内容'), self::item('📸', '拍照', '记录 图片'),
                self::item('🥇', '金牌', '第一 优秀'), self::item('🥈', '银牌', '第二 优秀'),
                self::item('🥉', '铜牌', '第三 鼓励'),
            ]],
            'travel' => ['label' => '出行/地点', 'icon' => '🚗', 'items' => [
                self::item('🚗', '汽车', '出行 运输'), self::item('🚕', '出租车', '出行 打车'),
                self::item('🚙', '越野车', '出行 车辆'), self::item('🚌', '巴士', '出行 班车'),
                self::item('🚎', '电车', '出行 城市'), self::item('🏎️', '赛车', '速度 性能'),
                self::item('🚓', '警车', '安全 执法'), self::item('🚑', '救护', '紧急 医疗'),
                self::item('🚒', '消防', '安全 应急'), self::item('🚲', '自行车', '出行 环保'),
                self::item('🛴', '滑板车', '出行 短途'), self::item('🚉', '车站', '物流 站点'),
                self::item('🚄', '高铁', '快速 出行'), self::item('🗽', '地标', '地点 城市'),
                self::item('🗼', '塔', '地点 城市'),
            ]],
            'objects' => ['label' => '物品', 'icon' => '💡', 'items' => [
                self::item('💡', '想法', '建议 方案'), self::item('🔦', '照明', '工具 检查'),
                self::item('🕯️', '蜡烛', '氛围 备用'), self::item('🧯', '灭火器', '安全 应急'),
                self::item('🛢️', '油桶', '物料 化工'), self::item('💸', '费用', '成本 支出'),
                self::item('📩', '收件', '消息 邮件'), self::item('📨', '来信', '消息 邮件'),
                self::item('📤', '发出', '发送 上传'), self::item('📥', '接收', '下载 接收'),
                self::item('📚', '资料', '文档 学习'), self::item('📖', '阅读', '文档 说明'),
                self::item('🔖', '标记', '收藏 重点'), self::item('🧷', '别针', '固定 附件'),
                self::item('🔗', '链接', '附件 关联'), self::item('🗳️', '投票', '选择 决策'),
                self::item('🧹', '清理', '维护 整理'),
            ]],
            'symbols' => ['label' => '符号', 'icon' => '➕', 'items' => [
                self::item('➕', '加', '增加 正数'), self::item('➖', '减', '减少 负数'),
                self::item('➗', '除', '计算 单价'), self::item('✖️', '乘', '计算 数量'),
                self::item('♾️', '无限', '长期 无限'), self::item('💲', '美元', '价格 货币'),
                self::item('💱', '汇率', '货币 换算'), self::item('™️', '商标', '品牌 标识'),
                self::item('©️', '版权', '版权 授权'), self::item('®️', '注册', '品牌 注册'),
                self::item('〰️', '波动', '变化 趋势'), self::item('➰', '循环', '流程 重复'),
                self::item('➿', '双循环', '迭代 刷新'), self::item('🔁', '重试', '重复 刷新'),
                self::item('🔂', '单曲循环', '重复 等待'), self::item('▶️', '开始', '启动 播放'),
                self::item('⏸️', '暂停', '等待 暂停'), self::item('⏹️', '停止', '结束 停止'),
                self::item('⏺️', '录制', '记录 开始'), self::item('⏭️', '下一个', '继续 跳过'),
                self::item('⏮️', '上一个', '返回 上一步'), self::item('⏩', '快进', '加快 推进'),
                self::item('⏪', '快退', '回退 撤销'), self::item('🔼', '上', '增加 向上'),
                self::item('🔽', '下', '减少 向下'), self::item('⏫', '快速上', '提升 加急'),
                self::item('⏬', '快速下', '降低 减速'), self::item('🆗', '可以', '确认 同意'),
                self::item('🆕', '新品', '新料 新版本'), self::item('🆒', '很酷', '不错 优秀'),
                self::item('🆓', '免费', '免费 赠送'), self::item('🆙', '升级', '提升 更新'),
                self::item('🆘', '求助', '紧急 求助'),
            ]],
        ];
    }

    private static function item(string $emoji, string $label, string $keywords): array
    {
        return ['emoji' => $emoji, 'label' => $label, 'keywords' => $keywords];
    }

    /** @return array<int,array{emoji:string,label:string,keywords:string,category:string,category_label:string}> */
    public static function all(): array
    {
        $out = []; $seen = [];
        foreach (self::categories() as $key => $category) {
            foreach ($category['items'] as $item) {
                if (isset($seen[$item['emoji']])) { continue; }
                $seen[$item['emoji']] = true;
                $item['category'] = $key;
                $item['category_label'] = $category['label'];
                $out[] = $item;
            }
        }
        return $out;
    }

    public static function count(): int
    {
        return count(self::all());
    }
}
