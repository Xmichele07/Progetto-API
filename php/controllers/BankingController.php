<?php
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class AlunniController
{
  public function index(Request $request, Response $response, $args){
    $mysqli_connection = new MySQLi('my_mariadb', 'root', 'ciccio', 'scuola');
    $result = $mysqli_connection->query("SELECT * FROM alunni");
    $results = $result->fetch_all(MYSQLI_ASSOC);

    $response->getBody()->write(json_encode($results));
    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }
  public function show(Request $request, Response $response, $args){
    $id = $args['id'];

    $mysqli_connection = new MySQLi('my_mariadb', 'root', 'ciccio', 'scuola');
    $result = $mysqli_connection->query("SELECT * FROM alunni WHERE id = $id");
    $alunno = $result->fetch_assoc();

    $response->getBody()->write(json_encode($alunno));
    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }
  public function create(Request $request, Response $response, $args){
    $data = $request->getParsedBody();

    $nome = $data['nome'];
    $cognome = $data['cognome'];
    $email = $data['email'];

    $mysqli_connection = new MySQLi('my_mariadb', 'root', 'ciccio', 'scuola');
    $mysqli_connection->query("
        INSERT INTO alunni (nome, cognome, email)
        VALUES ('$nome', '$cognome', '$email')
    ");

    $response->getBody()->write(json_encode([
        "message" => "Alunno creato con successo"
    ]));

    return $response->withHeader("Content-type", "application/json")->withStatus(201);
  }
  public function update(Request $request, Response $response, $args){
    $id = $args['id'];
    $data = $request->getParsedBody();

    $nome = $data['nome'];
    $cognome = $data['cognome'];
    $email = $data['email'];

    $mysqli_connection = new MySQLi('my_mariadb', 'root', 'ciccio', 'scuola');
    $mysqli_connection->query("
        UPDATE alunni 
        SET nome='$nome', cognome='$cognome', email='$email'
        WHERE id = $id
    ");

    $response->getBody()->write(json_encode([
        "message" => "Alunno aggiornato con successo"
    ]));

    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }
  public function destroy(Request $request, Response $response, $args){
    $id = $args['id'];

    $mysqli_connection = new MySQLi('my_mariadb', 'root', 'ciccio', 'scuola');
    $mysqli_connection->query("DELETE FROM alunni WHERE id = $id");

    $response->getBody()->write(json_encode([
        "message" => "Alunno eliminato con successo"
    ]));

    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }

}

class BankingController
{
  private $mysqli;

  public function __construct($mysqli){
    $this->mysqli = $mysqli;
  }

  private function json(Response $response, $data, $status = 200){
    $response->getBody()->write(json_encode($data));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
  }

  private function accountExists(int $accountId){
    $stmt = $this->mysqli->prepare("SELECT id, currency FROM accounts WHERE id = ?");
    $stmt->bind_param("i", $accountId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    return $res ?: null;
  }

  private function computeBalance(int $accountId) : float {
    $stmt = $this->mysqli->prepare("
      SELECT
        COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END),0) -
        COALESCE(SUM(CASE WHEN type = 'withdrawal' THEN amount ELSE 0 END),0) AS balance
      FROM transactions
      WHERE account_id = ?
    ");
    $stmt->bind_param("i", $accountId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return (float)($row['balance'] ?? 0);
  }

  public function getTransactions(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    if (!$this->accountExists($accountId)) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $stmt = $this->mysqli->prepare("SELECT id, account_id, type, amount, description, balance_after, created_at FROM transactions WHERE account_id = ? ORDER BY created_at ASC, id ASC");
    $stmt->bind_param("i", $accountId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    return $this->json($response, $rows);
  }

  public function getTransaction(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $txId = (int)$args['txId'];

    if (!$this->accountExists($accountId)) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $stmt = $this->mysqli->prepare("SELECT id, account_id, type, amount, description, balance_after, created_at FROM transactions WHERE id = ? AND account_id = ?");
    $stmt->bind_param("ii", $txId, $accountId);
    $stmt->execute();
    $tx = $stmt->get_result()->fetch_assoc();

    if (!$tx) {
      return $this->json($response, ['error' => 'Transaction not found'], 404);
    }

    return $this->json($response, $tx);
  }

  public function createDeposit(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $account = $this->accountExists($accountId);
    if (!$account) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $data = $request->getParsedBody();
    $amount = isset($data['amount']) ? (float)$data['amount'] : null;
    $description = $data['description'] ?? '';

    if ($amount === null || $amount <= 0) {
      return $this->json($response, ['error' => 'Amount must be > 0'], 400);
    }

    // compute current balance and new balance_after
    $current = $this->computeBalance($accountId);
    $newBalance = $current + $amount;

    $stmt = $this->mysqli->prepare("INSERT INTO transactions (account_id, type, amount, description, balance_after) VALUES (?, 'deposit', ?, ?, ?)");
    $stmt->bind_param("iddd", $accountId, $amount, $description, $newBalance);
    $ok = $stmt->execute();

    if (!$ok) {
      return $this->json($response, ['error' => 'Failed to create deposit'], 500);
    }

    return $this->json($response, [
      'message' => 'Deposit recorded',
      'id' => $this->mysqli->insert_id,
      'balance_after' => (float)$newBalance
    ], 201);
  }

  public function createWithdrawal(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $account = $this->accountExists($accountId);
    if (!$account) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $data = $request->getParsedBody();
    $amount = isset($data['amount']) ? (float)$data['amount'] : null;
    $description = $data['description'] ?? '';

    if ($amount === null || $amount <= 0) {
      return $this->json($response, ['error' => 'Amount must be > 0'], 400);
    }

    $current = $this->computeBalance($accountId);

    if ($amount > $current) {
      return $this->json($response, ['error' => 'Insufficient funds'], 422);
    }

    $newBalance = $current - $amount;

    $stmt = $this->mysqli->prepare("INSERT INTO transactions (account_id, type, amount, description, balance_after) VALUES (?, 'withdrawal', ?, ?, ?)");
    $stmt->bind_param("iddd", $accountId, $amount, $description, $newBalance);
    $ok = $stmt->execute();

    if (!$ok) {
      return $this->json($response, ['error' => 'Failed to create withdrawal'], 500);
    }

    return $this->json($response, [
      'message' => 'Withdrawal recorded',
      'id' => $this->mysqli->insert_id,
      'balance_after' => (float)$newBalance
    ], 201);
  }

  public function updateTransaction(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $txId = (int)$args['txId'];

    if (!$this->accountExists($accountId)) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $stmt = $this->mysqli->prepare("SELECT id FROM transactions WHERE id = ? AND account_id = ?");
    $stmt->bind_param("ii", $txId, $accountId);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) {
      return $this->json($response, ['error' => 'Transaction not found'], 404);
    }

    $data = $request->getParsedBody();
    $description = $data['description'] ?? null;
    if ($description === null) {
      return $this->json($response, ['error' => 'Description required'], 400);
    }

    $stmt = $this->mysqli->prepare("UPDATE transactions SET description = ? WHERE id = ? AND account_id = ?");
    $stmt->bind_param("sii", $description, $txId, $accountId);
    $ok = $stmt->execute();

    if (!$ok) {
      return $this->json($response, ['error' => 'Failed to update transaction'], 500);
    }

    return $this->json($response, ['message' => 'Transaction updated']);
  }

  public function deleteTransaction(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $txId = (int)$args['txId'];

    if (!$this->accountExists($accountId)) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    // allow delete only if it's the last transaction for the account
    $stmt = $this->mysqli->prepare("SELECT id FROM transactions WHERE account_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
    $stmt->bind_param("i", $accountId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
      return $this->json($response, ['error' => 'No transactions to delete'], 404);
    }
    if ((int)$row['id'] !== $txId) {
      return $this->json($response, ['error' => 'Can delete only the last transaction'], 422);
    }

    $stmt = $this->mysqli->prepare("DELETE FROM transactions WHERE id = ? AND account_id = ?");
    $stmt->bind_param("ii", $txId, $accountId);
    $ok = $stmt->execute();

    if (!$ok) {
      return $this->json($response, ['error' => 'Failed to delete transaction'], 500);
    }

    return $this->json($response, ['message' => 'Transaction deleted']);
  }

  public function getBalance(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $account = $this->accountExists($accountId);
    if (!$account) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $balance = $this->computeBalance($accountId);

    return $this->json($response, [
      'account_id' => $accountId,
      'currency' => strtoupper($account['currency']),
      'balance' => (float)$balance
    ]);
  }

  public function convertFiat(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $account = $this->accountExists($accountId);
    if (!$account) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $params = $request->getQueryParams();
    $to = strtoupper($params['to'] ?? '');
    if (!$to) {
      return $this->json($response, ['error' => 'Missing target currency'], 400);
    }

    $from = strtoupper($account['currency']);
    $balance = $this->computeBalance($accountId);

    $url = "https://api.frankfurter.dev/v1/latest?base={$from}&symbols={$to}";
    $json = @file_get_contents($url);
    if ($json === false) {
      return $this->json($response, ['error' => 'External exchange API unavailable'], 502);
    }
    $data = json_decode($json, true);
    if (!isset($data['rates'][$to])) {
      return $this->json($response, ['error' => 'Target currency not supported'], 400);
    }

    $rate = (float)$data['rates'][$to];
    $converted = round($balance * $rate, 2);

    return $this->json($response, [
      'account_id' => $accountId,
      'provider' => 'Frankfurter',
      'conversion_type' => 'fiat',
      'from_currency' => $from,
      'to_currency' => $to,
      'original_balance' => (float)$balance,
      'rate' => $rate,
      'converted_balance' => $converted,
      'date' => $data['date'] ?? null
    ]);
  }

  public function convertCrypto(Request $request, Response $response, $args){
    $accountId = (int)$args['id'];
    $account = $this->accountExists($accountId);
    if (!$account) {
      return $this->json($response, ['error' => 'Account not found'], 404);
    }

    $params = $request->getQueryParams();
    $to = strtoupper($params['to'] ?? '');
    if (!$to) {
      return $this->json($response, ['error' => 'Missing target crypto'], 400);
    }

    $from = strtoupper($account['currency']);
    $balance = $this->computeBalance($accountId);

    // Binance: check exchangeInfo for symbol = {TO}{FROM}, e.g. BTCEUR
    $symbol = $to . $from;
    $infoUrl = "https://api.binance.com/api/v3/exchangeInfo?symbol={$symbol}";
    $infoJson = @file_get_contents($infoUrl);
    if ($infoJson === false) {
      return $this->json($response, ['error' => 'Binance API unavailable'], 502);
    }
    $info = json_decode($infoJson, true);
    if (!isset($info['symbols']) || count($info['symbols']) === 0) {
      return $this->json($response, ['error' => 'Market pair not found on Binance', 'market_symbol' => $symbol], 400);
    }

    // get current price
    $priceUrl = "https://api.binance.com/api/v3/ticker/price?symbol={$symbol}";
    $priceJson = @file_get_contents($priceUrl);
    if ($priceJson === false) {
      return $this->json($response, ['error' => 'Binance price API unavailable'], 502);
    }
    $priceData = json_decode($priceJson, true);
    if (!isset($priceData['price'])) {
      return $this->json($response, ['error' => 'Price not available for market', 'market_symbol' => $symbol], 502);
    }

    $price = (float)$priceData['price'];
    if ($price <= 0) {
      return $this->json($response, ['error' => 'Invalid price received from Binance'], 502);
    }

    $convertedAmount = $balance / $price;
    // up to 8 decimals for crypto
    $convertedAmount = round($convertedAmount, 8);

    return $this->json($response, [
      'account_id' => $accountId,
      'provider' => 'Binance',
      'conversion_type' => 'crypto',
      'from_currency' => $from,
      'to_crypto' => $to,
      'market_symbol' => $symbol,
      'original_balance' => (float)$balance,
      'price' => $price,
      'converted_amount' => $convertedAmount
    ]);
  }
}
