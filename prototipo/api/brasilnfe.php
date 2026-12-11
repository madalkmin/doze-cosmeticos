<?php
// Cliente da API do BrasilNFE (emissão de NFC-e). Sem dependências: só cURL e JSON, PHP 7.4+.
// Este arquivo não é acessível pela web (.htaccess libera só o index.php); é incluído pela API.
//
// Referência: SDK oficial github.com/BrasilNFe/brasilnfe-php-sdk e brasilnfe.com.br/docs.
//  - Todas as chamadas são POST JSON em https://api.brasilnfe.com.br/services/Fiscal/<Metodo>
//  - Autenticação pelo cabeçalho "Token" (token da empresa, gerado no painel do BrasilNFE)
//  - tipoAmbiente: 1 = Produção (nota com valor fiscal), 2 = Homologação (teste, sem valor fiscal)
//  - A API devolve os campos em PascalCase ("ReturnNF", "ChaveNf"...); aqui a leitura ignora maiúsculas.
//
// O token NUNCA vai para o navegador: só o servidor fala com o BrasilNFE.

declare(strict_types=1);

const BNFE_URL_PADRAO = 'https://api.brasilnfe.com.br/services/Fiscal/';

// Configuração: variável de ambiente primeiro, depois config.php, depois o padrão.
// Assim funciona tanto com SetEnv/variáveis do servidor quanto só com o config.php da HostGator.
function bnfe_config(): array {
    static $c = null;
    if ($c !== null) return $c;
    $arq = __DIR__ . '/config.php';
    $cfg = is_file($arq) ? (require $arq) : [];
    if (!is_array($cfg)) $cfg = [];
    $v = function (string $env, string $chave, string $padrao) use ($cfg): string {
        $e = getenv($env);
        if ($e !== false && trim($e) !== '') return trim($e);
        if (isset($cfg[$chave]) && trim((string)$cfg[$chave]) !== '') return trim((string)$cfg[$chave]);
        return $padrao;
    };
    // Produção só quando alguém escreve 1 de propósito; qualquer outra coisa é homologação
    $ambiente = $v('BRASILNFE_AMBIENTE', 'brasilnfe_ambiente', '2') === '1' ? 1 : 2;
    $c = [
        'token' => $v('BRASILNFE_TOKEN', 'brasilnfe_token', ''),
        'ambiente' => $ambiente,
        'url' => rtrim($v('BRASILNFE_URL', 'brasilnfe_url', BNFE_URL_PADRAO), '/') . '/',
        // Grupo tributário cadastrado no painel do BrasilNFE. Quando preenchido, o BrasilNFE aplica
        // CFOP, CST/CSOSN, ICMS, PIS e COFINS do grupo e os padrões abaixo deixam de ser enviados.
        'cod_tributacao' => $v('BRASILNFE_COD_TRIBUTACAO', 'brasilnfe_cod_tributacao', ''),
        // Padrões fiscais usados quando o produto não tem o dado (CONFIRMAR COM O CONTADOR antes de produção)
        'cfop' => $v('BRASILNFE_CFOP', 'brasilnfe_cfop', '5102'),          // venda de mercadoria
        'csosn' => $v('BRASILNFE_CSOSN', 'brasilnfe_csosn', '102'),        // Simples Nacional sem crédito
        'pis_cofins_cst' => $v('BRASILNFE_PIS_COFINS_CST', 'brasilnfe_pis_cofins_cst', '99'),
        // NCM usado só em HOMOLOGAÇÃO quando o produto não tem NCM no cadastro (3304.99.90 = outros produtos de beleza)
        'ncm_teste' => $v('BRASILNFE_NCM_TESTE', 'brasilnfe_ncm_teste', '33049990'),
        'timeout' => (int)$v('BRASILNFE_TIMEOUT', 'brasilnfe_timeout', '60'),
    ];
    return $c;
}

// Integração ligada = existe token configurado. Sem token o sistema continua com a NFC-e simulada.
function bnfe_ativo(): bool { return bnfe_config()['token'] !== ''; }

// Lê um campo da resposta sem ligar para maiúsculas/minúsculas ("ReturnNF" = "returnNF")
function bnfe_campo($dados, string $chave, $padrao = null) {
    if (!is_array($dados)) return $padrao;
    if (array_key_exists($chave, $dados)) return $dados[$chave];
    foreach ($dados as $k => $v) if (is_string($k) && strcasecmp($k, $chave) === 0) return $v;
    return $padrao;
}

// Chamada HTTP. $bruto = true devolve o corpo sem decodificar JSON (usado no arquivo da nota).
function bnfe_post(string $metodo, array $corpo, bool $bruto = false) {
    $c = bnfe_config();
    if ($c['token'] === '') throw new RuntimeException('BrasilNFE sem token configurado (BRASILNFE_TOKEN).');
    if (!function_exists('curl_init')) throw new RuntimeException('O PHP do servidor está sem a extensão cURL.');
    $ch = curl_init($c['url'] . $metodo);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Token: ' . $c['token']],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => max(10, $c['timeout']),
    ]);
    $resp = curl_exec($ch);
    if ($resp === false) {
        $msg = curl_error($ch); curl_close($ch);
        throw new RuntimeException('Sem resposta do BrasilNFE: ' . $msg);
    }
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($http === 401 || $http === 403) throw new RuntimeException('O BrasilNFE recusou o token (HTTP ' . $http . '). Confira o BRASILNFE_TOKEN.');
    if ($http < 200 || $http >= 300) throw new RuntimeException('BrasilNFE respondeu HTTP ' . $http . ': ' . mb_substr(trim(strip_tags((string)$resp)), 0, 300));
    if ($bruto) return (string)$resp;
    $j = json_decode((string)$resp, true);
    if (!is_array($j)) throw new RuntimeException('Resposta do BrasilNFE não é JSON: ' . mb_substr((string)$resp, 0, 200));
    // O BrasilNFE responde HTTP 200 mesmo quando recusa o pedido (token inválido, serviço desativado,
    // certificado vencido...): nesse caso vem "status": 2 e a lista "erros". "status": 1 com "erros" é só aviso
    // (ex.: BR0008 "nenhum documento localizado" na consulta), por isso só o 2 vira exceção.
    if ((int)bnfe_campo($j, 'status', 0) === 2) {
        throw new BnfeRecusa('BrasilNFE recusou o pedido: ' . (bnfe_erros_texto($j) ?: 'sem motivo na resposta'));
    }
    return $j;
}

// Recusa do próprio BrasilNFE (não chegou à SEFAZ): token, cadastro da empresa, serviço desativado...
class BnfeRecusa extends RuntimeException {}

// Junta as mensagens de erro da resposta. A API usa formatos diferentes conforme o método:
// "Error"/"error" (texto, na emissão e no cancelamento) e "erros": [{codigo, descricao}] (nos demais).
function bnfe_erros_texto($r): string {
    if (!is_array($r)) return '';
    $msgs = [];
    $e = bnfe_campo($r, 'error');
    if (is_string($e) && trim($e) !== '') $msgs[] = trim($e);
    $lista = bnfe_campo($r, 'erros', []);
    if (is_array($lista)) foreach ($lista as $it) {
        if (is_string($it) && trim($it) !== '') { $msgs[] = trim($it); continue; }
        $d = trim((string)bnfe_campo($it, 'descricao', ''));
        $cod = trim((string)bnfe_campo($it, 'codigo', ''));
        if ($d !== '') $msgs[] = ($cod !== '' ? $cod . ' - ' : '') . $d;
    }
    return implode(' | ', array_unique($msgs));
}

function bnfe_digitos($v): string { return preg_replace('/\D+/', '', (string)($v ?? '')); }

// Código de barras de fábrica (GTIN) que a SEFAZ aceita no cEAN. Código interno da loja vira "SEM GTIN":
// mandar um código que não é GTIN válido dá a rejeição 611 (visto no teste real com o código interno "20000001").
// Exige 8, 12, 13 ou 14 dígitos, dígito verificador correto e prefixo fora das faixas de uso interno do GS1
// (GTIN-8 começando com 0 ou 2, GTIN-12 com 2 ou 4, GTIN-13 com 2, e o GTIN-13 dentro de um GTIN-14 com 2).
function bnfe_gtin(?string $codigo): string {
    $g = bnfe_digitos($codigo);
    $n = strlen($g);
    if (!in_array($n, [8, 12, 13, 14], true)) return 'SEM GTIN';
    $soma = 0;
    for ($i = $n - 2, $peso = 3; $i >= 0; $i--, $peso = $peso === 3 ? 1 : 3) $soma += (int)$g[$i] * $peso;
    if ((10 - $soma % 10) % 10 !== (int)$g[$n - 1]) return 'SEM GTIN';
    if (($n === 8 && in_array($g[0], ['0', '2'], true)) || ($n === 12 && in_array($g[0], ['2', '4'], true))
        || ($n === 13 && $g[0] === '2') || ($n === 14 && $g[1] === '2')) return 'SEM GTIN';
    return $g;
}

// O cadastro guarda "NCM / CFOP" num campo só (ex.: "3304.10.00 / 5102"). Separa os dois.
function bnfe_fiscal_produto(?string $fiscal): array {
    $partes = array_map('trim', explode('/', (string)$fiscal));
    $ncm = bnfe_digitos($partes[0] ?? '');
    $cfop = bnfe_digitos($partes[1] ?? '');
    return ['ncm' => strlen($ncm) === 8 ? $ncm : '', 'cfop' => strlen($cfop) === 4 ? $cfop : ''];
}

// Forma de pagamento do caixa → código tPag da NFC-e
function bnfe_forma_pagamento(string $forma): string {
    $f = mb_strtolower(trim($forma));
    if ($f === 'dinheiro') return '01';
    if (in_array($f, ['crédito', 'credito'], true)) return '03';
    if (in_array($f, ['débito', 'debito'], true)) return '04';
    // A loja usa Pix por chave/QR estático (BR Code gerado no caixa), não Pix de cobrança dinâmica
    if ($f === 'pix') return '20';
    return '99';
}

// Identificador da venda no BrasilNFE. A tentativa entra no final para permitir reenviar depois de uma rejeição.
function bnfe_identificador(int $vendaId, int $tentativa): string { return 'doze-venda-' . $vendaId . '-' . max(1, $tentativa); }

// Monta o JSON da NFC-e (modelo 65) a partir de uma venda gravada no banco.
// $itens: linhas de venda_itens com ean, sku e fiscal do produto; $pags: venda_pagamentos; $cliente: linha de clientes ou null.
// Devolve [payload, avisos]. Lança RuntimeException quando falta dado que impede a emissão.
function bnfe_montar_nfce(array $venda, array $itens, array $pags, ?array $cliente, int $tentativa = 1): array {
    $c = bnfe_config();
    $avisos = [];
    $semNcm = [];
    $bruto = 0.0;
    foreach ($itens as $i) $bruto += (int)$i['qtd'] * (float)$i['preco'];
    $desconto = round(min((float)$venda['desconto'], $bruto), 2);

    $produtos = [];
    $descRestante = $desconto;
    $ultimo = count($itens) - 1;
    foreach (array_values($itens) as $n => $i) {
        $qtd = (int)$i['qtd']; $preco = round((float)$i['preco'], 2);
        $totalItem = round($qtd * $preco, 2);
        // Desconto da venda rateado entre os itens pelo valor; o último leva a sobra do arredondamento
        $descItem = $n === $ultimo ? $descRestante : ($bruto > 0 ? round($desconto * $totalItem / $bruto, 2) : 0.0);
        $descItem = min($descItem, $totalItem); $descRestante = round($descRestante - $descItem, 2);

        $fiscal = bnfe_fiscal_produto($i['fiscal'] ?? null);
        $ncm = $fiscal['ncm'];
        if ($ncm === '') {
            if ($c['ambiente'] === 2) { $ncm = $c['ncm_teste']; $semNcm[] = $i['nome']; }
            else throw new RuntimeException('Produto sem NCM no cadastro: ' . $i['nome'] . '. Preencha o campo fiscal (NCM / CFOP) antes de emitir.');
        }
        $p = [
            'codProdutoServico' => (string)($i['sku'] ?: ($i['produto_id'] ?? $n + 1)),
            'nmProduto' => mb_substr((string)$i['nome'], 0, 120),
            // Só manda GTIN quando é EAN de fábrica válido; código interno vira "SEM GTIN"
            'ean' => bnfe_gtin($i['ean'] ?? null),
            'ncm' => $ncm,
            'unidadeComercial' => 'UN',
            'quantidade' => $qtd,
            'valorUnitario' => $preco,
            'valorTotal' => $totalItem,
            'origemProduto' => 0,
        ];
        if ($descItem > 0) $p['valorDesconto'] = $descItem;
        if ($c['cod_tributacao'] !== '') {
            $p['codTributacao'] = $c['cod_tributacao'];
        } else {
            $p['cfop'] = (int)($fiscal['cfop'] ?: $c['cfop']);
            $p['imposto'] = [
                'icms' => ['codSituacaoTributaria' => $c['csosn']],
                'pis' => ['codSituacaoTributaria' => $c['pis_cofins_cst']],
                'cofins' => ['codSituacaoTributaria' => $c['pis_cofins_cst']],
            ];
        }
        // Regra da SEFAZ na homologação: a descrição do 1º item tem de ser este texto (senão rejeição 373)
        if ($c['ambiente'] === 2 && $n === 0) $p['nmProduto'] = 'NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';
        $produtos[] = $p;
    }
    if ($semNcm) $avisos[] = 'Sem NCM no cadastro (usado NCM de teste ' . $c['ncm_teste'] . ' só na homologação): ' . implode(', ', $semNcm);

    $pagamentos = [];
    $troco = round((float)$venda['troco'], 2);
    foreach ($pags as $g) {
        $pg = ['indicadorPagamento' => 0, 'formaPagamento' => bnfe_forma_pagamento((string)$g['forma']), 'vlPago' => round((float)$g['valor'], 2)];
        // O troco vai no pagamento em dinheiro (o valor pago em dinheiro é o que a cliente entregou)
        if ($troco > 0 && $pg['formaPagamento'] === '01') { $pg['vlTroco'] = $troco; $troco = 0; }
        $pagamentos[] = $pg;
    }

    $payload = [
        'tipoAmbiente' => $c['ambiente'],
        'modeloDocumento' => 65,
        'finalidade' => 1,
        'naturezaOperacao' => 'VENDA AO CONSUMIDOR',
        'indicadorPresenca' => 1,
        'consumidorFinal' => true,
        // Identifica a venda no painel do BrasilNFE (e na consulta bnfe_consultar)
        'identificadorInterno' => bnfe_identificador((int)$venda['id'], $tentativa),
        'produtos' => $produtos,
        'pagamentos' => $pagamentos,
    ];
    // CPF na nota só quando a venda tem cliente com CPF válido no tamanho
    $doc = $cliente ? bnfe_digitos($cliente['cpf'] ?? '') : '';
    if (in_array(strlen($doc), [11, 14], true)) $payload['cliente'] = ['cpfCnpj' => $doc, 'nmCliente' => mb_substr((string)$cliente['nome'], 0, 60), 'indicadorIe' => 9];
    return [$payload, $avisos];
}

// Envia a NFC-e. Devolve status 'autorizada' ou 'rejeitada' com os dados da SEFAZ.
// 'rejeitada' cobre a rejeição da SEFAZ (motivo "SEFAZ 245 - ...") e a recusa do próprio BrasilNFE antes de
// enviar à SEFAZ (motivo "BrasilNFE: ..."): nos dois casos a nota com certeza não foi autorizada.
// Falha de rede ou resposta ilegível lança RuntimeException (vira 'erro': não se sabe se a SEFAZ autorizou).
function bnfe_emitir(array $payload): array {
    try { $r = bnfe_post('EnviarNotaFiscal', $payload); }
    catch (BnfeRecusa $e) {
        return ['status' => 'rejeitada', 'numero' => null, 'serie' => null, 'chave' => null, 'protocolo' => null, 'codigo' => null,
            'motivo' => mb_substr($e->getMessage(), 0, 500), 'avisos' => []];
    }
    $ret = bnfe_campo($r, 'returnNF', []);
    $ok = (bool)bnfe_campo($ret, 'ok', false);
    $erro = bnfe_erros_texto($r);
    $cod = bnfe_campo($ret, 'codStatusRespostaSefaz');
    $ds = trim((string)bnfe_campo($ret, 'dsStatusRespostaSefaz', ''));
    $avisos = bnfe_campo($r, 'avisos', []);
    if ($ok) $motivo = $ds;
    elseif ((int)$cod > 0 && $ds !== '') $motivo = 'SEFAZ ' . $cod . ' - ' . $ds;
    elseif ($erro !== '') $motivo = 'BrasilNFE: ' . $erro;
    else $motivo = 'Nota não autorizada (sem motivo na resposta)';
    return [
        'status' => $ok ? 'autorizada' : 'rejeitada',
        'numero' => bnfe_campo($ret, 'numero'),
        'serie' => bnfe_campo($ret, 'serie'),
        'chave' => bnfe_campo($ret, 'chaveNf'),
        'protocolo' => bnfe_campo($ret, 'numeroProtocolo'),
        'codigo' => $cod,
        'motivo' => mb_substr($motivo, 0, 500),
        'avisos' => is_array($avisos) ? $avisos : [],
    ];
}

// Procura no BrasilNFE a nota enviada com este identificador interno. Devolve null se o BrasilNFE não a recebeu.
// Usado antes de reenviar uma venda que ficou com 'erro' (sem resposta): se a nota já saiu, não manda de novo.
// Lança RuntimeException se a consulta falhar (aí não dá para saber, e o reenvio não deve acontecer).
function bnfe_consultar(string $identificador): ?array {
    $r = bnfe_post('ConsultarNotaFiscal', ['identificadorInterno' => $identificador, 'modeloDocumento' => 65,
        'tipoAmbiente' => bnfe_config()['ambiente']]);
    $n = bnfe_campo($r, 'nota');
    if (!bnfe_campo($r, 'encontrada', false) || !is_array($n)) return null;
    $emitida = (bool)bnfe_campo($n, 'emitida', false) && (string)bnfe_campo($n, 'numeroProtocolo', '') !== '';
    $cod = bnfe_campo($n, 'codStatusResposta');
    $ds = trim((string)bnfe_campo($n, 'dsStatusResposta', ''));
    return [
        'status' => $emitida ? 'autorizada' : 'rejeitada',
        'situacao' => bnfe_campo($n, 'dsStatus'), // texto do BrasilNFE: "Autorizada", "Rejeitada"...
        'numero' => bnfe_campo($n, 'numero'),
        'serie' => bnfe_campo($n, 'serie'),
        'chave' => bnfe_campo($n, 'chave'),
        'protocolo' => bnfe_campo($n, 'numeroProtocolo'),
        'ambiente' => bnfe_campo($n, 'codTipoAmbiente'),
        'codigo' => $cod,
        'motivo' => mb_substr($emitida ? $ds : ((int)$cod > 0 ? 'SEFAZ ' . $cod . ' - ' . $ds : ($ds ?: (string)bnfe_campo($n, 'dsStatus', ''))), 0, 500),
        'avisos' => [],
    ];
}

// Cancela uma NFC-e autorizada. Justificativa: 15 a 255 caracteres. Lança RuntimeException se a SEFAZ não aceitar.
function bnfe_cancelar(string $chave, string $justificativa, int $ambiente): array {
    $r = bnfe_post('CancelarNotaFiscal', [
        'chaveNF' => $chave,
        'justificativa' => $justificativa,
        'tipoAmbiente' => $ambiente, // tem que ser o mesmo ambiente em que a nota foi emitida
        'tipoDocumento' => 0,
    ]);
    $status = (int)bnfe_campo($r, 'status', 0);
    $cod = (int)bnfe_campo($r, 'codStatusRespostaSefaz', 0);
    $erro = bnfe_erros_texto($r);
    // 1 = evento processado; 135/155 = cancelamento homologado pela SEFAZ
    if ($status === 1 || in_array($cod, [135, 155], true)) return ['protocolo' => bnfe_campo($r, 'nuProtocolo'), 'motivo' => bnfe_campo($r, 'dsMotivo')];
    $motivo = $erro !== '' ? $erro : trim((string)bnfe_campo($r, 'dsMotivo', ''));
    throw new RuntimeException('A SEFAZ não cancelou a NFC-e' . ($cod ? ' (' . $cod . ')' : '') . ': ' . ($motivo ?: 'sem motivo na resposta'));
}

// DANFE NFC-e (cupom com QR Code). Devolve ['tipo' => 'html'|'pdf', 'conteudo' => bytes].
// No teste real o BrasilNFE devolveu o DANFE da NFC-e em HTML (base64), não em PDF, como a documentação deles
// indica ("HTML para NFC-e"); o PDF continua aceito caso venha. Com sucesso a resposta é o arquivo em base64
// (às vezes entre aspas, como string JSON). Com erro vem uma string JSON com a mensagem ("Token Inválido!")
// ou um objeto com "erros": a mensagem é repassada.
function bnfe_danfe(string $chave): array {
    $resp = trim(bnfe_post('ObterArquivoNotaFiscal', ['chaveNF' => $chave, 'fileType' => 2, 'tipoDocumentoFiscal' => 1], true));
    $j = json_decode($resp, true);
    if (is_array($j)) throw new RuntimeException('O BrasilNFE não devolveu o DANFE: ' . (bnfe_erros_texto($j) ?: 'resposta sem o arquivo'));
    $b64 = is_string($j) ? $j : trim($resp, '"');
    $arq = base64_decode($b64, true);
    if ($arq !== false && strncmp($arq, '%PDF', 4) === 0) return ['tipo' => 'pdf', 'conteudo' => $arq];
    if ($arq !== false && preg_match('/^\s*(<!doctype html|<html)/i', preg_replace('/^\xEF\xBB\xBF/', '', $arq))) return ['tipo' => 'html', 'conteudo' => $arq];
    $msg = trim(mb_substr($arq === false ? $b64 : '', 0, 200));
    throw new RuntimeException('O BrasilNFE não devolveu o DANFE' . ($msg !== '' ? ': ' . $msg : ' (arquivo em formato desconhecido).'));
}

// Situação do serviço de NFC-e da SEFAZ (bom para testar o token).
// Atenção: no teste real a API respondeu sempre "Produção" aqui, mesmo pedindo homologação; o ambiente que vale
// para a emissão é o tipoAmbiente do payload da nota (a resposta da emissão confirma em CodTipoAmbiente).
function bnfe_status_sefaz(): array {
    $r = bnfe_post('ConsultarStatusSefaz', ['modeloDocumento' => 65, 'tipoAmbiente' => bnfe_config()['ambiente']]);
    // A resposta real vem com os campos no primeiro nível; o SDK descreve um objeto "statusSefaz". Aceita os dois.
    $s = bnfe_campo($r, 'statusSefaz');
    if (!is_array($s)) $s = $r;
    return [
        'ambiente' => bnfe_campo($s, 'dsTipoAmbiente'),
        'codigo' => bnfe_campo($s, 'codStatusRespostaSefaz'),
        'situacao' => bnfe_campo($s, 'dsStatusRespostaSefaz'),
        'uf' => bnfe_campo($s, 'dsEstadoEmitente'),
        'erro' => bnfe_erros_texto($r) ?: null,
    ];
}
