<?php

// Servidor de mentira do provedor de e-mail: responde com o status pedido em ?status=NNN.
$status = (int) ($_GET['status'] ?? 200);
http_response_code($status);
echo $status >= 400 ? 'erro ao enviar para joao@exemplo.com: chave invalida' : '{"ok":true}';
