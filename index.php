<?php
session_start();
function call_api($method, $url, $token = null, $data = false) {
    $base_url = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']);
    $full_url = rtrim($base_url, '/') . '/' . ltrim($url, '/');

    $curl = curl_init();

    switch ($method) {
        case "POST":
            curl_setopt($curl, CURLOPT_POST, 1);
            if (is_array($data) || is_object($data)) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
            }
            break;
        case "GET":
        default:
            if (is_array($data) && !empty($data)) {
                $full_url = sprintf("%s?%s", $full_url, http_build_query($data));
            }
    }
    
    curl_setopt($curl, CURLOPT_URL, $full_url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($curl, CURLOPT_TIMEOUT, 30);

    $headers = [
        "Content-Type: application/json",
    ];
    if ($token) {
        $headers[] = "Authorization: Bearer " . $token;
    }
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

    $result = curl_exec($curl);
    if (curl_errno($curl)) {
        return ['error' => 'Erro no cURL: ' . curl_error($curl)];
    }
    curl_close($curl);

    return json_decode($result, true);
}

function get_api_token() {
    if (isset($_SESSION['api_token']) && !empty($_SESSION['api_token'])) {
        return $_SESSION['api_token'];
    }

    $credentials = [
        "username" => "admin",
        "password" => "admin_pass"
    ];

    $response = call_api('POST', 'api/auth', null, $credentials);

    if (isset($response['token'])) {
        $_SESSION['api_token'] = $response['token'];
        return $response['token'];
    }

    return null;
}

$api_token = get_api_token();
$error_message = null;
$history_data = [];
$items_data = [];
$users_data = [];

if (!$api_token) {
    $error_message = "Erro de autenticação com a API. Verifique as credenciais no `get_api_token()`.";
} else {
    $selected_tag = $_GET['tag_rfid'] ?? '';

    $api_params = [];
    if (!empty($selected_tag)) $api_params['tag_rfid'] = $selected_tag;
    
    $history_data = call_api('GET', 'api/history', $api_token, $api_params);
    
    $items_data = call_api('GET', 'api/items', $api_token);
    
    $users_data = json_decode(file_get_contents('users.json'), true);

    $item_map = [];
    foreach ($items_data as $item) {
        $item_map[$item['tag_rfid']] = $item['name'];
    }

    $user_map = [];
    foreach ($users_data as $user) {
        $user_map[$user['username']] = $user['full_name'] . ' (' . $user['role'] . ')';
    }
}

$end_of_life_locations = ['Vendido', 'Descartado', 'Consumido', 'Baixado'];

$total_items = count($items_data);
$total_movements = count($history_data);
$total_eol_items = 0;
foreach ($items_data as $item) {
    if (in_array($item['localização_atual'], $end_of_life_locations)) {
        $total_eol_items++;
    }
}

$selected_item_details = null;
if (!empty($selected_tag) && is_array($items_data)) {
    foreach ($items_data as $item) {
        if ($item['tag_rfid'] === $selected_tag) {
            $selected_item_details = $item;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard de Histórico RFID (via API)</title>
    <style>
        body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;margin:20px;background-color:#f4f7f6;color:#333}.container{max-width:1000px;margin:0 auto}h1{color:#2c3e50}.stats-summary{display:flex;gap:20px;margin-bottom:20px}.stat-card{background-color:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.05);flex:1}.stat-card h3{margin:0 0 5px 0;font-size:16px;color:#7f8c8d;text-transform:uppercase}.stat-card p{margin:0;font-size:28px;font-weight:bold;color:#34495e}.filter-form{background-color:#fff;padding:15px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.05);margin-bottom:20px;display:flex;flex-wrap:wrap;align-items:center;gap:15px}.filter-group{display:flex;flex-direction:column}.filter-group label{font-weight:bold;font-size:12px;margin-bottom:5px}.filter-group select,.filter-form button{padding:8px 12px;border:1px solid #ddd;border-radius:4px;font-size:14px}.filter-form button{background-color:#3498db;color:white;cursor:pointer;border-color:#3498db;align-self:flex-end}.filter-form a{color:#7f8c8d;text-decoration:none;font-size:14px;align-self:flex-end}.item-dossier{background-color:#fff;padding:20px;margin-bottom:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.05);border-left:5px solid #3498db}.item-dossier h2{margin:0 0 15px 0;color:#2c3e50}.item-dossier-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}.item-dossier-grid div{font-size:14px}.item-dossier-grid strong{display:block;color:#555;font-size:12px;text-transform:uppercase}table{width:100%;border-collapse:collapse;box-shadow:0 2px 4px rgba(0,0,0,0.1);background-color:#fff}th,td{padding:12px 15px;text-align:left;border-bottom:1px solid #ddd}thead tr{background-color:#34495e;color:#fff}.date-header-row{background-color:#f9f9f9}.date-header{font-weight:bold;color:#34495e;font-size:16px}.location-from{color:#e74c3c}.location-to{color:#2ecc71;font-weight:bold}.item-end-of-life{opacity:0.7;font-style:italic}.item-end-of-life .location-to{color:#c0392b;background-color:#fbeee6;font-weight:bold}.error-box{background-color:#e74c3c;color:white;padding:15px;border-radius:8px}
    </style>
</head>
<body>
    <div class="container">
        <h1>Dashboard de Rastreamento de Itens (via API)</h1>

        <?php if ($error_message): ?>
            <div class="error-box">
                <strong>Erro:</strong> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <div class="stats-summary">
            <div class="stat-card">
                <h3>Total de Itens</h3>
                <p><?php echo $total_items; ?></p>
            </div>
            <div class="stat-card">
                <h3>Movimentações (Filtradas)</h3>
                <p><?php echo $total_movements; ?></p>
            </div>
            <div class="stat-card">
                <h3>Itens Finalizados</h3>
                <p><?php echo $total_eol_items; ?></p>
            </div>
        </div>

        <form action="" method="GET" class="filter-form">
            <div class="filter-group">
                <label for="tag_rfid">Filtrar por Item:</label>
                <select name="tag_rfid" id="tag_rfid">
                    <option value="">-- Todos os Itens --</option>
                    <?php if (is_array($items_data)) foreach ($items_data as $item): ?>
                        <option 
                            value="<?php echo htmlspecialchars($item['tag_rfid']); ?>"
                            <?php if ($item['tag_rfid'] === $selected_tag) echo 'selected'; ?>
                        >
                            <?php echo htmlspecialchars($item['name'] . ' (' . $item['tag_rfid'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Filtrar</button>
            <?php if (!empty($selected_tag)): ?>
                <a href="index.php">Limpar filtros</a>
            <?php endif; ?>
        </form>

        <?php if ($selected_item_details): ?>
            <div class="item-dossier">
                <h2><?php echo htmlspecialchars($selected_item_details['name']); ?></h2>
                <div class="item-dossier-grid">
                    <div>
                        <strong>TAG RFID</strong>
                        <?php echo htmlspecialchars($selected_item_details['tag_rfid']); ?>
                    </div>
                    <div>
                        <strong>Localização Atual</strong>
                        <?php echo htmlspecialchars($selected_item_details['localização_atual']); ?>
                    </div>
                    <div>
                        <strong>Data de Criação</strong>
                        <?php echo date('d/m/Y', strtotime($selected_item_details['created_at'])); ?>
                    </div>
                    <div>
                        <strong>Descrição</strong>
                        <?php echo htmlspecialchars($selected_item_details['description']); ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>Item (Tag)</th>
                    <th>De (Origem)</th>
                    <th>Para (Destino)</th>
                    <th>Data e Hora</th>
                    <th>Movido Por</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($history_data)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center;">Nenhum histórico encontrado.</td>
                    </tr>
                <?php endif; ?>

                <?php 
                $current_date_group = "";
                setlocale(LC_TIME, 'pt_BR', 'pt_BR.utf-8', 'portuguese');
                
                if (is_array($history_data)) foreach ($history_data as $log): 
                    $log_date = date('Y-m-d', strtotime($log['at']));
                    $log_date_display = strftime('%d de %B de %Y', strtotime($log['at']));
                    
                    if ($log_date !== $current_date_group) {
                        echo '<tr class="date-header-row"><td colspan="5" class="date-header">Movimentações de ' . $log_date_display . '</td></tr>';
                        $current_date_group = $log_date;
                    }

                    $tag = $log['tag_rfid'];
                    $item_name = $item_map[$tag] ?? $tag;
                    $from_location = $log['from'] ?? '<i>(Entrada no sistema)</i>';
                    $to_location = $log['to'];
                    $timestamp = date('d/m/Y H:i:s', strtotime($log['at']));
                    
                    $by_username = $log['by'];
                    $by_display = $user_map[$by_username] ?? $by_username;

                    $row_class = '';
                    if (in_array($to_location, $end_of_life_locations)) {
                        $row_class = 'item-end-of-life';
                    }
                ?>
                <tr class="<?php echo $row_class; ?>">
                    <td><?php echo htmlspecialchars($item_name . ' (' . $tag . ')'); ?></td>
                    <td class="location-from"><?php echo $from_location; ?></td>
                    <td class="location-to"><?php echo htmlspecialchars($to_location); ?></td>
                    <td><?php echo $timestamp; ?></td>
                    <td><?php echo htmlspecialchars($by_display); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>