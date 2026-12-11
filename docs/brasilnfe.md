# NFC-e real pelo BrasilNFE

O caixa emite a NFC-e (modelo 65) pela API do [BrasilNFE](https://www.brasilnfe.com.br/docs). Só o servidor PHP fala com o BrasilNFE: o token nunca vai para o navegador.

## Arquivos
| Arquivo | O que faz |
|---|---|
| `prototipo/api/brasilnfe.php` | Cliente da API (cURL + JSON, sem Composer, PHP 7.4+): monta a NFC-e, emite, cancela, baixa o DANFE e consulta a SEFAZ |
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
   BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --danfe CHAVE_DE_44_DIGITOS
   ```
2. No banco, importe `sql/migracao-001-nfce-brasilnfe.sql` uma vez (bancos novos já recebem as colunas pelo `schema.sql`).
3. Preencha `brasilnfe_token` no `config.php` (ambiente `2`), entre no sistema com login real e faça uma venda com **Concluir e emitir NFC-e**.

## Como funciona
- **Emissão:** a venda é gravada primeiro (estoque, caixa, pagamentos). Depois do commit o servidor envia a NFC-e. Se a SEFAZ rejeitar ou a internet cair, a venda **continua gravada** com a nota `rejeitada` ou `erro`, o cupom mostra o motivo e aparece o botão **Emitir NFC-e de novo**.
- **Reenvio:** depois de uma rejeição sai como envio novo (`identificadorInterno` `doze-venda-<id>-<tentativa>`). Depois de um `erro` (sem resposta, não se sabe se a SEFAZ autorizou) o reenvio usa o **mesmo** identificador. Mesmo assim, antes de reenviar uma venda com `erro`, confira no painel do BrasilNFE se a nota já não saiu.
- **Cancelamento:** se a venda tem NFC-e autorizada, o servidor cancela primeiro na SEFAZ (motivo com 15+ letras, regra da SEFAZ). Se a SEFAZ recusar (ex.: passou do prazo), a venda não é cancelada e o erro aparece na tela.
- **Cupom:** o resumo do sistema mostra número, série, protocolo e chave. O cupom fiscal com QR Code é o **DANFE oficial** (PDF gerado pelo BrasilNFE), no botão **DANFE oficial**.
- **Dados enviados:** itens (SKU, nome, EAN de fábrica ou "SEM GTIN", NCM e CFOP do campo fiscal do produto), desconto da venda rateado entre os itens, pagamentos (Dinheiro 01 com troco, Crédito 03, Débito 04, Pix 20 = Pix estático) e CPF do cliente quando a venda tem cliente com CPF.
- Em homologação o 1º item sai com a descrição obrigatória da SEFAZ ("NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL").

## Antes de ir para produção (com o contador)
- Regime tributário e CSOSN/CST corretos; o ideal é cadastrar um grupo tributário no painel do BrasilNFE e usar `BRASILNFE_COD_TRIBUTACAO`.
- Cosméticos e perfumaria em SP costumam ter **substituição tributária** (CFOP 5405, CSOSN 500, **CEST** obrigatório). O cadastro ainda não tem CEST.
- NCM em todos os produtos: em produção a emissão é bloqueada para produto sem NCM.
- Cartão: o envio vai sem bandeira e sem CNPJ da credenciadora (maquininha não integrada). Confirmar se a SEFAZ-SP aceita assim.
- Certificado A1 e CSC da loja cadastrados no painel do BrasilNFE.
