# Landing page — Monte seu primeiro PC Gamer

**Status: implantação pendente; nenhum deploy autorizado por este arquivo.**

## Artefatos já produzidos

O pacote `landing-page-muito-mais-tech.zip` está na biblioteca do projeto Ebooks e contém a pasta `monte-seu-pc-gamer/`, com `index.html`, `style.css`, `app.js` e 13 imagens WebP ilustrativas. Há um pacote privado separado `kit-ebook-e-bonus-kiwify.zip`, que NÃO deve ser colocado em `public_html` ou neste repositório.

## Instalação aprovada pelo proprietário

- Destino: `public_html/monte-seu-pc-gamer/` no site `muitomaistech.com`.
- Não extrair `landing-page-muito-mais-tech.zip` na raiz substituindo o site inteiro.
- Não sobrescrever `index.html` da raiz, `tech-finder/`, integrações Awin, banco de dados, cron, configurações privadas ou outros departamentos.
- Publicar somente os arquivos da pasta da landing e verificar que o preço e o checkout Kiwify ainda são válidos.
- Manter anúncios Google Ads desligados, conforme autorização.

## Prevenção contra perda do catálogo Awin/KaBuM

Esta branch parte de `produtos/awin-kabum-catalogo-20261222`, que continha **11 commits não incorporados à main** no momento da criação (22/12/2026). Não fazer merge automático nem configurar auto-deploy sem comparar os arquivos com a Hostinger em produção. Os dados e configurações privadas do feed não devem entrar no repositório.

## Checklist de homologação

1. Backup da hospedagem e confirmação de caminho.
2. Validar HTML, CSS, JS, imagens e simulador em desktop/mobile.
3. Verificar os links Awin mantendo os parâmetros de afiliado originais; não confundir clique com venda.
4. Validar URL e preço da Kiwify e disponibilidade do ebook atualizado + quatro bônus antes de oferecer o pacote.
5. Conferir `https://muitomaistech.com/#tech-finder`, catálogo, API pública, autenticação administrativa e atualização agendada.
6. Confirmar meta `robots` (a prévia está noindex) e configurar rastreamento de conversões antes de ativar mídia paga.
7. Verificar `https://muitomaistech.com/monte-seu-pc-gamer/` com conteúdo esperado, não somente status HTTP 200.

**Esta branch contém apenas instruções de implantação até que os arquivos do ZIP sejam transferidos. Não constitui publicação.**
