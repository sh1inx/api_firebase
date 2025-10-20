<?php
require '../vendor/autoload.php';

use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;
use \Firebase\JWT\ExpiredException;
use \Firebase\JWT\SignatureInvalidException;

header('Content-Type: application/json');

define('SECRET_KEY', 'SUA_CHAVE_SECRETA_MUITO_FORTE_AQUI'); 
define('ALGORITHM', 'HS256');

$script_name = $_SERVER['SCRIPT_NAME']; 

$base_dir = dirname($script_name); 

$request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$route = substr($request_uri, strlen($base_dir));

if (strlen($route) > 1 && substr($route, -1) === '/') {
    $route = rtrim($route, '/');
}

if (empty($route)) {
    $route = '/';
}


try {
    switch ($route) {
        case '/':
            echo json_encode(['message' => 'API de Rastreamento. Use /auth para logar.']);
            break;

        case '/auth':
            handle_auth();
            break;

        case '/history':
            $token_data = verify_token();
            handle_history($token_data);
            break;

        case '/items':
            $token_data = verify_token();
            handle_items($token_data);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Endpoint não encontrado.']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erro interno no servidor.', 'message' => $e->getMessage()]);
}

function handle_auth() {
    $input = json_decode(file_get_contents('php://input'), true);
    if (empty($input['username']) || empty($input['password'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Usuário e senha são obrigatórios.']);
        return;
    }

    $users = json_decode(file_get_contents('../users.json'), true);
    $found_user = null;

    foreach ($users as $user) {
        if ($user['username'] === $input['username']) {
            $found_user = $user;
            break;
        }
    }

    if ($found_user && $input['password'] === $found_user['password']) {
        $iat = time();
        $exp = $iat + 3600;

        $payload = [
            'iss' => 'http://localhost',
            'aud' => 'http://localhost',
            'iat' => $iat,
            'exp' => $exp,
            'data' => [
                'username' => $found_user['username'],
                'full_name' => $found_user['full_name'],
                'role' => $found_user['role']
            ]
        ];

        $jwt = JWT::encode($payload, SECRET_KEY, ALGORITHM);
        echo json_encode(['token' => $jwt, 'expires_in' => $exp]);

    } else {
        http_response_code(401);
        echo json_encode(['error' => 'Credenciais inválidas.']);
    }
}

function verify_token() {
    $headers = getallheaders();
    $auth_header = $headers['Authorization'] ?? $headers['authorization'] ?? null;

    if (!$auth_header) {
        http_response_code(401);
        echo json_encode(['error' => 'Token de autorização não encontrado.']);
        exit;
    }

    list($type, $token) = explode(' ', $auth_header, 2);
    if (strcasecmp($type, 'Bearer') !== 0 || empty($token)) {
        http_response_code(401);
        echo json_encode(['error' => 'Token mal formatado. Use o formato Bearer.']);
        exit;
    }

    try {
        $decoded = JWT::decode($token, new Key(SECRET_KEY, ALGORITHM));
        return $decoded->data;
    } catch (ExpiredException $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Token expirado.']);
        exit;
    } catch (SignatureInvalidException $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Assinatura do token inválida.']);
        exit;
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Token inválido.', 'message' => $e->getMessage()]);
        exit;
    }
}

function handle_history($token_data) {

    $history = json_decode(file_get_contents('../history.json'), true);
    
    $filter_tag = $_GET['tag_rfid'] ?? null;

    if ($filter_tag) {
        $filtered_history = array_filter($history, function($entry) use ($filter_tag) {
            return $entry['tag_rfid'] == $filter_tag;
        });
        echo json_encode(array_values($filtered_history));
    } else {
        echo json_encode($history);
    }
}

function handle_items($token_data) {
    
    $filter_tag = $_GET['tag_rfid'] ?? null;
    $items = json_decode(file_get_contents('../items.json'), true);

    if ($filter_tag) {
        $found_item = null;
        foreach ($items as $item) {
            if ($item['tag_rfid'] === $filter_tag) {
                $found_item = $item;
                break;
            }
        }

        if ($found_item) {
            $history = json_decode(file_get_contents('../history.json'), true);

            $item_history = array_filter($history, function($entry) use ($filter_tag) {
                return $entry['tag_rfid'] == $filter_tag;
            });

            usort($item_history, function($a, $b) {
                return strtotime($b['at']) - strtotime($a['at']);
            });

            $last_state = !empty($item_history) ? $item_history[0] : null;

            $response = [
                'item' => $found_item,
                'last_state' => $last_state
            ];
            echo json_encode($response);

        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Item não encontrado com esta tag_rfid.']);
        }

    } else {
        echo json_encode($items);
    }
}
?>