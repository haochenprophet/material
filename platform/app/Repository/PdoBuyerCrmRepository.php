<?php
declare(strict_types=1);

/** Buyer/customer CRM: customer, contacts, opportunities. */
final class PdoBuyerCrmRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function saveCustomer(string $code, string $name, string $type = 'buyer', string $owner = '', string $email = '', string $phone = '', float $credit = 0): int
    {
        $code = trim($code); $name = trim($name);
        if ($code === '' || $name === '') { throw new InvalidArgumentException('客户编码/名称不能为空'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_customer WHERE code=?');
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $stmt = $this->pdo->prepare('UPDATE sc_customer SET name=?, customer_type=?, owner=?, email=?, phone=?, credit_limit=? WHERE id=?');
            $stmt->execute([$name, $type, $owner, $email, $phone, $credit, (int) $id]);
            return (int) $id;
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_customer (code,name,customer_type,owner,status,credit_limit,email,phone) VALUES (?,?,?,?,\'active\',?,?,?)');
        try {
            $stmt->execute([$code, $name, $type, $owner, $credit, $email, $phone]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
            // 并发首次创建撞唯一键：回读并更新，保持 saveCustomer 幂等。
            $find = $this->pdo->prepare('SELECT id FROM sc_customer WHERE code=?');
            $find->execute([$code]);
            $id = $find->fetchColumn();
            if ($id === false) {
                throw $e;
            }
            $stmt = $this->pdo->prepare('UPDATE sc_customer SET name=?, customer_type=?, owner=?, email=?, phone=?, credit_limit=? WHERE id=?');
            $stmt->execute([$name, $type, $owner, $email, $phone, $credit, (int) $id]);
            return (int) $id;
        }
    }

    public function addContact(int $customerId, string $name, string $role = '', string $email = '', string $phone = '', bool $primary = false): int
    {
        if (trim($name) === '') { throw new InvalidArgumentException('联系人姓名不能为空'); }
        $this->assertCustomer($customerId);
        $stmt = $this->pdo->prepare('INSERT INTO sc_contact (customer_id,name,role,email,phone,primary_flag) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$customerId, trim($name), $role, $email, $phone, $primary ? 1 : 0]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addOpportunity(int $customerId, ?int $projectId, string $title, string $stage = 'lead', float $amount = 0, ?string $expected = null): int
    {
        if (trim($title) === '') { throw new InvalidArgumentException('商机标题不能为空'); }
        $this->assertCustomer($customerId);
        $stmt = $this->pdo->prepare('INSERT INTO sc_opportunity (customer_id,project_id,title,stage,amount,status,expected_date) VALUES (?,?,?,?,?,\'open\',?)');
        $stmt->execute([$customerId, $projectId, trim($title), $stage, $amount, $expected]);
        return (int) $this->pdo->lastInsertId();
    }

    private function assertCustomer(int $customerId): void
    {
        if ($customerId < 1) { throw new InvalidArgumentException('客户 ID 非法'); }
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_customer WHERE id=? LIMIT 1');
        $stmt->execute([$customerId]);
        if ($stmt->fetchColumn() === false) { throw new RuntimeException('客户不存在'); }
    }

    /** @return array<int, array<string,mixed>> */
    public function customers(int $limit = 500): array
    {
        $limit = max(1, min(1000, $limit));
        return $this->pdo->query('SELECT * FROM sc_customer ORDER BY id DESC LIMIT ' . $limit)->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findCustomer(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_customer WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string,mixed>> */
    public function contacts(int $customerId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_contact WHERE customer_id=? ORDER BY primary_flag DESC, id ASC');
        $stmt->execute([$customerId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string,mixed>> */
    public function opportunities(int $customerId = 0, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        if ($customerId > 0) {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_opportunity WHERE customer_id=? ORDER BY id DESC LIMIT ' . $limit);
            $stmt->execute([$customerId]);
            return $stmt->fetchAll() ?: [];
        }
        return $this->pdo->query('SELECT * FROM sc_opportunity ORDER BY id DESC LIMIT ' . $limit)->fetchAll() ?: [];
    }

    /** @return array{customers:int,contacts:int,open_opportunities:int,pipeline:float} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT
            (SELECT COUNT(*) FROM sc_customer) AS customers,
            (SELECT COUNT(*) FROM sc_contact) AS contacts,
            (SELECT COUNT(*) FROM sc_opportunity WHERE status='open') AS open_opportunities,
            (SELECT COALESCE(SUM(amount),0) FROM sc_opportunity WHERE status='open') AS pipeline")->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'customers' => (int) ($row['customers'] ?? 0),
            'contacts' => (int) ($row['contacts'] ?? 0),
            'open_opportunities' => (int) ($row['open_opportunities'] ?? 0),
            'pipeline' => (float) ($row['pipeline'] ?? 0),
        ];
    }
}
