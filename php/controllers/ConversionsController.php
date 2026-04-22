<?php
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class CertificazioniController
{
  private function getConnection(){
    return new MySQLi('my_mariadb', 'root', 'ciccio', 'scuola');
  }

  public function index(Request $request, Response $response, $args){
    $conn = $this->getConnection();
    $result = $conn->query("SELECT * FROM certificazioni");
    $results = $result->fetch_all(MYSQLI_ASSOC);

    $response->getBody()->write(json_encode($results));
    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }

  public function show(Request $request, Response $response, $args){
    $id = (int)$args['id'];

    $conn = $this->getConnection();
    $stmt = $conn->prepare("SELECT * FROM certificazioni WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    $result = $stmt->get_result();
    $cert = $result->fetch_assoc();

    $response->getBody()->write(json_encode($cert));
    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }

  public function getByAlunno(Request $request, Response $response, $args){
    $alunno_id = (int)$args['alunno_id'];

    $conn = $this->getConnection();
    $stmt = $conn->prepare("SELECT * FROM certificazioni WHERE alunno_id = ?");
    $stmt->bind_param("i", $alunno_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $results = $result->fetch_all(MYSQLI_ASSOC);

    $response->getBody()->write(json_encode($results));
    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }

  public function create(Request $request, Response $response, $args){
    $data = $request->getParsedBody();

    $titolo = $data['titolo'];
    $ente = $data['ente'];
    $data_conseguimento = $data['data_conseguimento'];
    $alunno_id = (int)$data['alunno_id'];

    $conn = $this->getConnection();
    $stmt = $conn->prepare("
      INSERT INTO certificazioni (titolo, ente, data_conseguimento, alunno_id)
      VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("sssi", $titolo, $ente, $data_conseguimento, $alunno_id);
    $stmt->execute();

    $response->getBody()->write(json_encode([
      "message" => "Certificazione creata",
      "id" => $conn->insert_id
    ]));

    return $response->withHeader("Content-type", "application/json")->withStatus(201);
  }

  public function update(Request $request, Response $response, $args){
    $id = (int)$args['id'];
    $data = $request->getParsedBody();

    $titolo = $data['titolo'];
    $ente = $data['ente'];
    $data_conseguimento = $data['data_conseguimento'];

    $conn = $this->getConnection();
    $stmt = $conn->prepare("
      UPDATE certificazioni
      SET titolo = ?, ente = ?, data_conseguimento = ?
      WHERE id = ?
    ");
    $stmt->bind_param("sssi", $titolo, $ente, $data_conseguimento, $id);
    $stmt->execute();

    $response->getBody()->write(json_encode([
      "message" => "Certificazione aggiornata"
    ]));

    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }

  public function destroy(Request $request, Response $response, $args){
    $id = (int)$args['id'];

    $conn = $this->getConnection();
    $stmt = $conn->prepare("DELETE FROM certificazioni WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    $response->getBody()->write(json_encode([
      "message" => "Certificazione eliminata"
    ]));

    return $response->withHeader("Content-type", "application/json")->withStatus(200);
  }
}