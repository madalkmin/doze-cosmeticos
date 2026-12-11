# NFC-e real pelo BrasilNFE

O caixa emite a NFC-e (modelo 65) pela API do [BrasilNFE](https://www.brasilnfe.com.br/docs). Só o servidor PHP fala com o BrasilNFE: o token nunca vai para o navegador.

## Arquivos
| Arquivo | O que faz |
|---|---|
| `prototipo/api/brasilnfe.php` | Cliente da API (cURL + JSON, sem Composer, PHP 7.4+): monta a NFC-e, emite, consulta a nota, cancela, baixa o DANFE e consulta a SEFAZ |
| `prototipo/api/index.php` | Usa o cliente em `venda.criar`, `venda.cancelar` e nas ações novas `nfce.emitir`, `nfce.danfe`, `nfce.status` |
| `prototipo/api/brasilnfe-teste.php` | Teste do token pelo terminal, sem banco (sempre homologação) |
| `sql/migracao-001-nfce-brasilnfe.sql` | Colunas novas em `vendas` para guardar a nota real |
| `.env.example`, `prototipo/api/config.exemplo.php` | Variáveis de configuração |

## Configuração
Cada valor pode vir de uma variável de ambiente (prioridade) ou do `prototipo/api/config.php` (chave em minúsculas). Na HostGator o mais simples é o `config.php`, que já não vai para o GitHub.

| Variável | `config.php` | Padrão | Para que serve |
|---|---|---|---|
| `BRASILNFE_TOKEN` | `brasilnfe_token` | vazio | Token da empresa no painel do BrasilNFE. **Vazio = integração desligada** (NFC-e continua simulada) |
| `BRASILNFE_AMBIENTE` | `brasilnfe_ambiente` | `2` | `2` homologação (teste, sem valor fiscal) · `1` produção |
| `BRASILNFE_COD_TRIBUTACAO` | `brasilnfe_cod_tributacao` | vazio | Grupo tributário do painel do BrasilNFE. Se preenchido, o BrasilNFE aplica CFOP/CSOSN/PIS/COFINS do grupo |
| `BRASILNFE_CFOP` | `brasilnfe_cfop` | `5102` | CFOP quando o produto não tem CFOP no campo fiscal |
| `BRASILNFE_CSOSN` | `brasilnfe_csosn` | `102` | CSOSN do ICMS (Simples Nacional) |
| `BRASILNFE_PIS_COFINS_CST` | `brasilnfe_pis_cofins_cst` | `99` | CST de PIS e COFINS |
| `BRASILNFE_NCM_TESTE` | `brasilnfe_ncm_teste` | `33049990` | NCM usado **só em homologação** quando o produto não tem NCM |
| `BRASILNFE_URL` | `brasilnfe_url` | `https://api.brasilnfe.com.br/services/Fiscal/` | Endereço da API |
| `BRASILNFE_TIMEOUT` | `brasilnfe_timeout` | `60` | Segundos de espera pela resposta |

## Como testar (homologação)
1. Teste o token sem o site:
   ```bash
   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php            # status da SEFAZ
   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --emitir   # emite uma NFC-e de teste de R$ 10,00
   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --danfe CHAVE_DE_44_DIGITOS          # salva danfe-teste.html
   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --consultar doze-venda-123-1         # situação da nota no BrasilNFE
   ```
   O token é o **da empresa** (painel do BrasilNFE, cadastro da empresa), não o token pessoal da conta.
2. No banco, importe `sql/migracao-001-nfce-brasilnfe.sql` uma vez (bancos novos já recebem as colunas pelo `schema.sql`).
3. Preencha `brasilnfe_token` no `config.php` (ambiente `2`), entre no sistema com login real e faça uma venda com **Concluir e emitir NFC-e**.

## Como funciona
- **Emissão:** a venda é gravada primeiro (estoque, caixa, pagamentos). Depois do commit o servidor envia a NFC-e. Se a SEFAZ rejeitar ou a internet cair, a venda **continua gravada** com a nota `rejeitada` ou `erro`, o cupom mostra o motivo e aparece o botão **Emitir NFC-e de novo**.
- **Mensagens:** o motivo gravado na venda diz quem recusou: `SEFAZ 245 - Rejeição: ...` (a SEFAZ analisou e rejeitou) ou `BrasilNFE: ...` (o BrasilNFE barrou antes de enviar: token, cadastro da empresa, serviço desativado). Nos dois casos a nota com certeza não saiu e dá para reenviar.
- **Reenvio:** depois de uma rejeição sai como envio novo (`identificadorInterno` `doze-venda-<id>-<tentativa>`). Depois de um `erro` (sem resposta, não se sabe se a SEFAZ autorizou) o servidor **primeiro consulta o BrasilNFE** por esse identificador: se a nota já foi autorizada, só grava os dados (não emite de novo); se foi rejeitada, envia como tentativa nova; se o BrasilNFE não a recebeu, reenvia com o mesmo identificador; se a consulta falhar, não envia nada e pede para tentar de novo.
- **Envio interrompido:** uma venda que ficou mais de 5 minutos em `emitindo` (o PHP parou no meio do envio) é tratada como `erro`: dá para reenviar ou cancelar, sempre com a consulta antes.
- **Cancelamento:** se a venda tem NFC-e autorizada, o servidor cancela primeiro na SEFAZ (motivo com 15+ letras, regra da SEFAZ; prazo de **30 minutos** depois da autorização para NFC-e). Se a SEFAZ recusar (ex.: passou do prazo), a venda não é cancelada e o erro aparece na tela. Venda com `erro` também consulta o BrasilNFE antes: se a nota saiu, ela é cancelada na SEFAZ junto.
- **Cupom:** o resumo do sistema mostra número, série, protocolo e chave. O cupom fiscal com QR Code é o **DANFE oficial** gerado pelo BrasilNFE, no botão **DANFE oficial**. Para NFC-e o BrasilNFE devolve o DANFE em **HTML** (não PDF); o site mostra numa aba nova, isolado (sem rodar scripts), com o botão **Imprimir DANFE**. Se vier PDF, abre o PDF.
- **Dados enviados:** itens (SKU, nome, código de barras de fábrica válido ou "SEM GTIN" — código interno da loja, dígito verificador errado ou faixa de uso interno do GS1 vira "SEM GTIN" para não dar a rejeição 611, NCM e CFOP do campo fiscal do produto), desconto da venda rateado entre os itens, pagamentos (Dinheiro 01 com troco, Crédito 03, Débito 04, Pix 20 = Pix estático) e CPF do cliente quando a venda tem cliente com CPF.
- Em homologação o 1º item sai com a descrição obrigatória da SEFAZ ("NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL").

## O que o teste real em homologação mostrou (11/12/2026)
- Token da empresa válido; SEFAZ-SP de NFC-e em operação; a resposta da emissão confirma `CodTipoAmbiente: 2` (Homologação).
- A consulta de status (`ConsultarStatusSefaz`) responde sempre "Produção", mesmo pedindo homologação: ignore esse campo; o ambiente da nota é o `tipoAmbiente` do envio.
- Erros do BrasilNFE chegam com HTTP 200: `"status": 2` + `"erros": [...]` (status, consulta), `"Error"` (emissão, cancelamento) ou uma string solta (DANFE). O cliente lê os três formatos.
- Recusas vistas, na ordem em que foram resolvidas: IE não cadastrada no painel do BrasilNFE → **245 "CNPJ Emitente não cadastrado"** (a SEFAZ-SP ainda não reconhece a loja como emissora de NFC-e em homologação: credenciamento da NFC-e e CSC de homologação com a contadora; pode levar horas para liberar). A 611 (GTIN inválido) aparecia antes da 245 com código interno de produto e foi corrigida.
- Ainda **não** foi possível ver uma nota autorizada, o DANFE real de nota autorizada nem o cancelamento na SEFAZ real: esses caminhos foram testados com o servidor simulado, usando os formatos de resposta reais.

## Antes de ir para produção (com o contador)
- Regime tributário e CSOSN/CST corretos; o ideal é cadastrar um grupo tributário no painel do BrasilNFE e usar `BRASILNFE_COD_TRIBUTACAO`.
- **Substituição tributária: não se aplica.** Segundo a contadora (11/12/2026), a ICMS-ST de perfumaria, cosméticos, dermocosméticos e higiene pessoal em SP foi encerrada em 1º/04/2026: as vendas saem com **CFOP 5102** e **CSOSN 102**, sem CEST (os padrões atuais). No sistema isso vira um grupo fiscal "Venda sem ST" (tela Configurações › Grupos fiscais, na branch `teste`).
- **Pendente com a contadora:** CST de PIS/COFINS (cosméticos podem ser monofásicos, o que muda o código; hoje o padrão é `99`) e o NCM de cada produto (virá das notas de compra).
- NCM em todos os produtos: em produção a emissão é bloqueada para produto sem NCM.
- Cartão: o envio vai sem bandeira e sem CNPJ da credenciadora (maquininha não integrada). Confirmar se a SEFAZ-SP aceita assim.
- Certificado A1, IE e CSC da loja cadastrados no painel do BrasilNFE (empresa > NFC-e: os campos de CSC de **produção** e de **homologação** são separados; cada ambiente da SEFAZ-SP tem o seu CSC).
- Ativar o serviço de NFC-e no painel do BrasilNFE (aparece "Serviço Desativado"; em homologação a emissão funcionou mesmo assim).
- Pix: o envio usa `20` (Pix estático, QR fixo). O exemplo da documentação do BrasilNFE usa `17` (Pix dinâmico, de cobrança). Confirmar qual a loja usa.
