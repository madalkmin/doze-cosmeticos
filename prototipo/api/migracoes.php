<?php
// Migrações automáticas do banco. Cada arquivo api/migracoes/NNN-nome.sql roda UMA vez em cada banco
// (teste e produção), na primeira chamada à API depois da publicação. O que já rodou fica na tabela
// schema_migracoes. Não é acessível pela web (.htaccess); é incluído pelo index.php.
//
// Regras para escrever uma migração nova:
//  - nome com número na frente, em ordem (003-..., 004-...); nunca renomear nem editar uma que já rodou;
//  - um comando por vez, terminado em ";" no fim da linha; comentários com "--" no começo da linha;
//  - cada comando precisa poder rodar de novo: CREATE TABLE IF NOT EXISTS, UPDATE com WHERE...
//    "Já existe" (coluna, índice, tabela, chave) é ignorado, para o caso de alguém ter importado à mão.

declare(strict_types=1);

// Erros do MySQL/MariaDB que significam "isto já foi feito": tabela, coluna, índice ou chave estrangeira já existem
const MIGRACAO_JA_FEITO = [1050, 1060, 1061, 1826];

function migracoes_pendentes(PDO $pdo): array {
    $arqs = glob(__DIR__ . '/migracoes/*.sql') ?: [];
    sort($arqs, SORT_STRING);
    if (!$arqs) return [];
    try { $feitas = $pdo->query('SELECT id FROM schema_migracoes')->fetchAll(PDO::FETCH_COLUMN); }
    catch (PDOException $e) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migracoes (id VARCHAR(120) NOT NULL PRIMARY KEY, aplicada_em DATETIME NOT NULL)
            ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $feitas = [];
    }
    $pend = [];
    foreach ($arqs as $a) { $id = basename($a, '.sql'); if (!in_array($id, $feitas, true)) $pend[$id] = $a; }
    return $pend;
}

// Separa o arquivo em comandos: tira linhas de comentário e corta em ";" no fim da linha
function migracao_comandos(string $sql): array {
    $linhas = array_filter(preg_split('/\R/', $sql), fn($l) => !preg_match('/^\s*--/', $l));
    return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', implode("\n", $linhas))), 'strlen'));
}

// Aplica o que falta. Se um comando falhar de verdade, para ali (não marca a migração) e registra no log;
// o site continua funcionando com o banco como está, e tenta de novo na próxima chamada.
function migrar(PDO $pdo): void {
    try {
        if (!migracoes_pendentes($pdo)) return;
        // Duas chamadas ao mesmo tempo: só uma aplica, a outra espera e encontra tudo feito
        if ((int)$pdo->query("SELECT GET_LOCK('doze_migracoes', 30)")->fetchColumn() !== 1) return;
        try {
            foreach (migracoes_pendentes($pdo) as $id => $arq) {
                foreach (migracao_comandos((string)file_get_contents($arq)) as $cmd) {
                    try { $pdo->exec($cmd); }
                    catch (PDOException $e) {
                        $cod = (int)($e->errorInfo[1] ?? 0);
                        // Chave estrangeira repetida no MariaDB vem como 1005 com "errno: 121"
                        if (in_array($cod, MIGRACAO_JA_FEITO, true) || ($cod === 1005 && strpos($e->getMessage(), '121') !== false)) continue;
                        throw $e;
                    }
                }
                $pdo->prepare('INSERT INTO schema_migracoes (id, aplicada_em) VALUES (?, ?)')->execute([$id, gmdate('Y-m-d H:i:s')]);
                error_log('[doze migração] aplicada: ' . $id);
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('doze_migracoes')");
        }
    } catch (Throwable $e) {
        error_log('[doze migração] falhou: ' . $e->getMessage());
    }
}
