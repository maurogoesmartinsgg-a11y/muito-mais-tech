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
