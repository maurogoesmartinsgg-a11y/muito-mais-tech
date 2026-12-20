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
