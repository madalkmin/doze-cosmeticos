# Doze Cosméticos · Sistema de Gestão

Sistema web interno da loja (PDV, estoque, clientes, financeiro). Visão geral e decisões em [PROJETO.md](PROJETO.md).

- Front: `prototipo/` (HTML/JS estático)
- API: `prototipo/api/index.php` (PHP + MySQL). Copie `config.exemplo.php` para `config.php` e preencha.
- Banco: `sql/schema.sql` (e migrações `sql/migracao-*.sql` para bancos já existentes)

## NFC-e (BrasilNFE)
A emissão real de NFC-e usa a API do BrasilNFE. Guia completo em [docs/brasilnfe.md](docs/brasilnfe.md).

Para ligar em teste (homologação):
1. Importe `sql/migracao-001-nfce-brasilnfe.sql` no banco (uma vez).
2. Preencha `brasilnfe_token` no `prototipo/api/config.php`, ou a variável de ambiente `BRASILNFE_TOKEN` (veja `.env.example`). `BRASILNFE_AMBIENTE` fica em `2` (homologação).
3. Teste o token: `BRASILNFE_TOKEN=seu_token php prototipo/api/brasilnfe-teste.php --emitir`

Sem token o sistema continua com a NFC-e simulada.
