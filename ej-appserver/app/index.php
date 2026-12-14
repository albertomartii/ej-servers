<?php
$db = new PDO('sqlite:/var/www/datos/libro.db');
$db->exec('CREATE TABLE IF NOT EXISTS mensajes (id INTEGER PRIMARY KEY, texto TEXT, fecha TEXT)');

if (!empty($_POST['texto'])) {
    $st = $db->prepare("INSERT INTO mensajes (texto, fecha) VALUES (?, datetime('now'))");
    $st->execute([$_POST['texto']]);
    header('Location: /');
    exit;
}

$filas = $db->query('SELECT texto, fecha FROM mensajes ORDER BY id DESC')->fetchAll();
?>
<h1>Libro de visitas</h1>
<p>Servidor web: <?= $_SERVER['SERVER_SOFTWARE'] ?></p>
<p>Servidor de aplicaciones: PHP <?= PHP_VERSION ?> · contenedor <?= gethostname() ?></p>
<form method="post">
  <input name="texto" placeholder="Escribe un mensaje">
  <button>Enviar</button>
</form>
<ul>
<?php foreach ($filas as $f): ?>
  <li><?= htmlspecialchars($f['texto']) ?> (<?= $f['fecha'] ?>)</li>
<?php endforeach; ?>
</ul>