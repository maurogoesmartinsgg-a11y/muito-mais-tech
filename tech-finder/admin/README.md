# Painel privado do Tech Finder

O painel usa o mesmo MySQL e a configuração privada existente do Tech Finder. Não contém credenciais ou integrações externas.

## Ativação inicial (somente proprietário)

1. No gerenciador de arquivos da Hostinger, navegue para **fora de public_html**, no mesmo diretório de `techfinder-private.php` (normalmente a raiz do domínio).
2. Crie `techfinder-admin-setup.txt` com uma senha aleatória longa, de 18 a 72 caracteres ASCII, em uma única linha. Não publique esse arquivo no GitHub nem dentro de public_html. Não compartilhe a senha. Restrinja a leitura ao usuário da hospedagem.
3. Acesse `https://muitomaistech.com/tech-finder/admin/` em HTTPS, entre com essa senha. O painel gera um hash da senha no banco e tenta remover o arquivo de ativação. Se o arquivo persistir, remova-o no gerenciador de arquivos. Não é necessário reativar a cada deploy.

Se o banco não permitir criar tabelas, solicite essa permissão ao administrador do banco; não exponha credenciais e não altere o banco existente. O painel cria tabelas próprias tf_manual_products, tf_manual_offers, tf_manual_media, tf_admin_auth e tf_admin_attempts.

## Utilização

- Escolha um modelo existente ou cadastre um novo. Dê nome, categoria, marca opcional, imagem URL/arquivo, especificações (uma por linha usando dois pontos), perfis e fonte.
- Crie uma oferta por loja. Informe URL HTTPS e, se souber, preço e data reais de consulta; deixe vazio se não tiver cotação. Sem API, nenhuma oferta é consultada automaticamente.
- A primeira oferta manual substitui os dados antigos de oferta do modelo no comparador, sem alterar o cadastro original nem os artigos. Novas ofertas podem ser adicionadas ou arquivadas. O preço manual deixa de entrar na busca por orçamento após sete dias; o link permanece.
- Arquive produtos desmarcando "Produto publicado". Cadastros são armazenados no MySQL, não no GitHub. As futuras revisões do catálogo de referência não sobrescrevem as tabelas manuais.
- A senha é armazenada em hash no banco, HTTPS, sessão com prazo e proteção CSRF e limite de tentativas. Preserve backups do banco (incluindo imagens) e não publique arquivos de configuração privada.

## Caixa de entrada de links
A guia inicial do painel autenticado separa os links ainda não pesquisados dos produtos públicos. A tabela `tf_link_inbox` é criada no mesmo banco MySQL quando o administrador entra na guia. Nenhum link pendente ou rascunho entra em `catalog.php`.

1. Cadastre loja, link HTTPS e preço opcional, ou até 50 links da mesma loja (sem preço em lote).
2. Baixe `tech-finder-pendencias.json` e anexe à conversa do ChatGPT. O arquivo contém IDs, categorias, produtos existentes, artigos habilitados e formato de retorno.
3. Pesquise o modelo exato e retorne `{"drafts":[...]}` com apenas fichas verificadas. Para imagens locais, publique previamente o arquivo em `/imagens/` ou `/tech-finder/`. Use referências autorizadas e sinalize ilustrações. Não faça scraping de lojas sem permissão, não invente preços nem especificações.
4. Importe o JSON (até 100 fichas por arquivo, até 1 MB). A operação é atômica e não altera o catálogo.
5. Revise e selecione as fichas a publicar. Os links originais são preservados; preços manuais de outras lojas expiram no filtro após 7 dias. Links Amazon saem sem preço manual. Produtos com um ID existente recebem nova oferta sem apagar a oferta anterior.
6. Os artigos com `<script src="/tech-finder/article-offers.js?v=1" defer></script>` exibem as fichas publicadas explicitamente vinculadas por caminho de artigo. Nenhum bloco aparece caso a lista esteja vazia. Novos artigos devem incluir esse mesmo script. O comparador permanece independente.

A importação depende de acesso à sessão privada; sem integração, o ChatGPT não lê o banco nem publica fichas pesquisadas diretamente nele. Não compartilhe credenciais.


## Integração Awin / KaBuM! (piloto privado)

Na guia **Integrações**, um administrador autenticado pode carregar o CSV ou GZIP
da Awin. A prévia seleciona até cinco produtos disponíveis por grupo (Hardware,
Computadores, Periféricos, Celular & Smartphone), no máximo 20. A prévia expira
após 30 minutos e exige confirmação explícita para inserir pendências.
O arquivo precisa conter as colunas padrão, recomendadas, marca e disponibilidade.
O importador exige PHP com zlib e mbstring, CSV UTF-8 separado por vírgula, até
12 MB compactados/48 MB descompactados. Ajuste os limites PHP de upload/POST
apenas se necessário e após autorização de DEVOPS.

Para testar a conexão remota **depois da aprovação de implantação**, regenere a
chave de feed previamente exposta, gere um novo endereço na Awin com
CSV/vírgula/GZIP e conteúdo adulto desativado e salve somente a URL em
`techfinder-awin-feed.txt`, fora de public_html, no mesmo diretório de
`techfinder-private.php`. Restrinja a leitura ao usuário da hospedagem.
Nunca envie o endereço com a chave, token, senha ou arquivo privado ao GitHub.
A URL é lida apenas pelo PHP; o download exige cURL, HTTPS para productdata.awin.com
e não segue redirecionamentos. Use **Baixar e gerar prévia do feed** para testar.
O token de acesso pessoal não é necessário para o download deste Data Feed.
A integração remota ainda não verifica disponibilidade em tempo real.

**Importar para revisão** cria somente pendências em `tf_link_inbox` e metadados
em `tf_awin_pilot` (tabela nova, privada). A importação é transacional e ignora
URLs, IDs Awin e códigos KaBuM detectáveis em registros existentes. O limite é
20 registros de piloto no total, inclusive importações repetidas. Os valores
do feed ficam nos metadados de revisão, não são registrados como cotações
verificadas, porque este catálogo não informou data da atualização do preço.
Não altera fichas, ofertas manuais, catálogo.json, catálogo público nem artigos.
Produtos permanecem pendentes até revisão e publicação explicitamente separadas.
Não há vinculação automática entre variantes de lojas distintas.

O piloto não configura cron, atualização automática de estoque/preços nem
publicação. Essas etapas dependem de validação e autorização posterior. Faça backup
do banco antes de eventual deploy e teste em banco isolado. Não rode testes de
integração contra o banco de produção.


## Catálogo completo Awin / KaBuM! (após aprovação)

A tabela separada `tf_awin_catalog` contém somente itens automáticos do feed remoto configurado.
Sincronize no painel autenticado (botão **Sincronizar catálogo completo**) ou agende diariamente
o script CLI `tech-finder/jobs/awin-sync.php` no cron da Hostinger usando o PHP da hospedagem
e o caminho absoluto do arquivo. O script não responde a chamadas web. Não inclua a URL secreta no cron.
A sincronização exige um snapshot válido, de pelo menos 100 produtos; uma queda superior a 30%
em relação ao último inventário ativo é bloqueada para revisão. Dados anteriores não são apagados.
Itens ausentes em um snapshot válido são desativados; novos itens disponíveis entram automaticamente.
Preços são os valores informados pelo feed, com data da consulta, nunca confirmados diretamente na loja.
Após 48 horas sem atualização, o preço automático não aparece na busca por orçamento.
A origem, EAN e MPN são exibidos quando informados, sem inventar especificações ou compatibilidade.
O catálogo público suprime duplicatas por URL ou IDs detectáveis e não altera ofertas manuais,
pendências do piloto ou artigos. Variações diferentes não são combinadas automaticamente. 
Teste o cron em ambiente isolado e verifique a primeira sincronização e a contagem pública.
