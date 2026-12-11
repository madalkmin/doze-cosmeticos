<?php
// Teste rápido do token do BrasilNFE pelo terminal, sem banco de dados e sem o site.
// Sempre em HOMOLOGAÇÃO (notas de teste, sem valor fiscal). Bloqueado na web pelo .htaccess.
//
//   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php            → consulta o status da SEFAZ
//   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --emitir   → emite uma NFC-e de teste (R$ 10,00)
//   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --danfe CHAVE → salva o DANFE em danfe-teste.html (ou .pdf)
//   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --consultar doze-venda-123-1 → situação da nota no BrasilNFE

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
putenv('BRASILNFE_AMBIENTE=2'); // nunca produção neste script
require __DIR__ . '/brasilnfe.php';

if (!bnfe_ativo()) { fwrite(STDERR, "Defina BRASILNFE_TOKEN (ou brasilnfe_token no config.php).\n"); exit(1); }
$arg = $argv[1] ?? '';
try {
    if ($arg === '--danfe') {
        $chave = bnfe_digitos($argv[2] ?? '');
        if (strlen($chave) !== 44) throw new RuntimeException('Informe a chave de 44 dígitos.');
        $d = bnfe_danfe($chave);
        file_put_contents('danfe-teste.' . $d['tipo'], $d['conteudo']);
        echo "DANFE salvo em danfe-teste.{$d['tipo']}\n";
        exit(0);
    }
    if ($arg === '--consultar') {
        $id = trim((string)($argv[2] ?? ''));
        if ($id === '') throw new RuntimeException('Informe o identificador interno (ex.: doze-venda-123-1).');
        $c = bnfe_consultar($id);
        if ($c === null) { echo "Nenhuma nota com o identificador $id no BrasilNFE.\n"; exit(0); }
        print_r($c);
        exit(0);
    }
    echo "Status da SEFAZ (NFC-e, homologação):\n";
    print_r(bnfe_status_sefaz());
    if ($arg !== '--emitir') exit(0);

    $venda = ['id' => time() % 100000, 'desconto' => 0, 'troco' => 0];
    $itens = [['produto_id' => 1, 'sku' => 'DZ-TESTE', 'nome' => 'NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL',
        'ean' => '', 'fiscal' => '3304.99.90 / 5102', 'qtd' => 1, 'preco' => 10.00]];
    $pags = [['forma' => 'Dinheiro', 'valor' => 10.00]];
    [$payload, $avisos] = bnfe_montar_nfce($venda, $itens, $pags, null);
    echo "\nEnviando NFC-e de teste...\n";
    $r = bnfe_emitir($payload);
    print_r($r);
    echo "Identificador: {$payload['identificadorInterno']} (use com --consultar)\n";
    exit($r['status'] === 'autorizada' ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro: ' . $e->getMessage() . "\n");
    exit(1);
}
