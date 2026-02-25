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
