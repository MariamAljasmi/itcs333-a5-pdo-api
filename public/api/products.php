<?php
declare(strict_types=1);


header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
function respond(int $status, mixed $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function get_valid_id(): ?int
{
    if (!isset($_GET['id']) || $_GET['id'] === '') {
        return null;
    }
    if (!is_string($_GET['id']) || !ctype_digit($_GET['id']) || (int) $_GET['id'] <= 0) {
        respond(404, ['error' => 'not found']);
    }
    return (int) $_GET['id'];
}

function validate_body(mixed $body): array
{
    $fields = [];
    if (!is_array($body)) {
        return ['body' => 'invalid JSON'];
    }

    if (!isset($body['name']) || !is_string($body['name']) || mb_strlen(trim($body['name'])) < 1 || mb_strlen(trim($body['name'])) > 100) {
        $fields['name'] = 'required, 1-100 chars';
    }

    if (!isset($body['price']) || is_bool($body['price']) || !is_numeric($body['price']) || (float) $body['price'] < 0) {
        $fields['price'] = 'required, number >= 0';
    }

    if (array_key_exists('stock', $body) && $body['stock'] !== null) {
        if (is_bool($body['stock']) || filter_var($body['stock'], FILTER_VALIDATE_INT) === false || (int) $body['stock'] < 0) {
            $fields['stock'] = 'optional int >= 0';
        }
    }

    return $fields;
}

try {
    $id = get_valid_id();

    if ($method === 'GET') {
        if ($id !== null) {
            $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                respond(404, ['error' => 'not found']);
            }
            respond(200, [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'price' => (float) $row['price'],
                'stock' => (int) $row['stock'],
            ]);
        }

        $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id ASC');
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = array_map(fn(array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'price' => (float) $r['price'],
            'stock' => (int) $r['stock'],
        ], $rows);
        respond(200, $result);
    }

    if ($method === 'POST') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        $fields = validate_body($body);
        if ($fields !== []) {
            respond(422, ['error' => 'validation', 'fields' => $fields]);
        }

        $name = trim($body['name']);
        $price = (float) $body['price'];
        $stock = isset($body['stock']) ? (int) $body['stock'] : 0;

        $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
        $stmt->execute([':name' => $name, ':price' => $price, ':stock' => $stock]);
        $newId = (int) $pdo->lastInsertId();

        respond(201, [
            'id' => $newId,
            'name' => $name,
            'price' => $price,
            'stock' => $stock,
        ]);
    }

    if ($method === 'PUT') {
        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $check = $pdo->prepare('SELECT id FROM products WHERE id = :id');
        $check->execute([':id' => $id]);
        if (!$check->fetch(PDO::FETCH_ASSOC)) {
            respond(404, ['error' => 'not found']);
        }

        $body = json_decode((string) file_get_contents('php://input'), true);
        $fields = validate_body($body);
        if ($fields !== []) {
            respond(422, ['error' => 'validation', 'fields' => $fields]);
        }

        $name = trim($body['name']);
        $price = (float) $body['price'];
        $stock = isset($body['stock']) ? (int) $body['stock'] : 0;

        $stmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
        $stmt->execute([':name' => $name, ':price' => $price, ':stock' => $stock, ':id' => $id]);

        respond(200, [
            'id' => $id,
            'name' => $name,
            'price' => $price,
            'stock' => $stock,
        ]);
    }

    if ($method === 'DELETE') {
        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, ['deleted' => true]);
    }

    respond(405, ['error' => 'method not allowed']);
} catch (Throwable $e) {
    respond(500, ['error' => 'internal server error']);
}
http_response_code(501);
echo json_encode(['error' => 'not implemented']);
