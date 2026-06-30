<?php
/**
 * Configuração do MavenDoc Proxy (handler PHP universal).
 *
 * COPIE este arquivo para "config.php" e edite os valores abaixo.
 *   cp config.example.php config.php
 *
 * Usado pelas integrações Apache, Nginx e Varnish.
 */

return array(

	/* ------------------------------------------------------------------ */
	/*  OBRIGATÓRIO                                                        */
	/* ------------------------------------------------------------------ */

	// Sua API KEY do MavenDoc.
	'api_key'      => 'COLE_SUA_API_KEY_AQUI',

	// Ambiente: 'prod' (produção) ou 'hlg' (homologação).
	'environment'  => 'prod',

	// Pasta raiz pública do site (onde ficam os arquivos servidos).
	// Ex.: '/var/www/html'  ou  '/usr/share/nginx/html'
	'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? '/var/www/html',

	/* ------------------------------------------------------------------ */
	/*  OPCIONAL                                                          */
	/* ------------------------------------------------------------------ */

	// Caminhos que NÃO devem ser anonimizados (um por item do array).
	// Se a URL do PDF contiver algum desses trechos, ele é entregue normal.
	'exceptions'   => array(
		// '/modelos-publicos/',
		// '/editais-abertos/',
	),

	// Comportamento se o MavenDoc falhar:
	//   'closed' = NÃO entrega o original (seguro, recomendado).
	//   'open'   = entrega o original (pode vazar — não recomendado).
	'failure_mode' => 'closed',

	// Pasta de cache (precisa ser gravável pelo usuário do servidor web).
	'cache_dir'    => sys_get_temp_dir() . '/mavendoc-cache',

	// Tempo de cache em segundos (padrão 12h).
	'cache_ttl'    => 43200,

	// Salt secret (opcional). Só preencha se o seu serviço NÃO devolve o
	// campo "salt" e você quer que o handler calcule via HMAC-SHA256.
	'salt_secret'  => '',

);
