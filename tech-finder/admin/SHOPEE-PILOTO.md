# Piloto Shopee | Muito Mais Tech (23/12/2026)

**Não é deploy autorizado.** Branch isolada baseada na versão Awin
`produtos/awin-kabum-catalogo-20261222` (8856f91c). A main e a hospedagem
podem ter alterações posteriores independentes. Não substituir diretórios do
site nem fazer merge/deploy dessa branch inteira. A entrega contém apenas
arquivos novos. Não habilita cron nem publicação automática.

## Pré-requisitos na Hostinger (etapa futura, após aprovação)
1. DEVOPS: confirmar a versão efetivamente instalada e os caminhos; realizar
   backup verificável dos arquivos e exportar o MySQL existente (inclusive Awin,
   inbox, produtos manuais e imagens). Guardar fora de public_html, com acesso
   restrito; verificar que é possível restaurar. Sem backup, não executar queue.
2. Rotacionar o Secret anteriormente exposto. Na raiz do domínio, **fora de
   public_html**, junto de techfinder-private.php, criar shopee-private.json
   com permissão 600 e dados inseridos diretamente pelo proprietário:
   ```json
   {"app_id":"SEU_APP_ID","secret":"SEU_NOVO_SECRET"}
   ```
   Nunca colocar credenciais em chat, GitHub, URL, logs ou código público.
3. Conferir PHP CLI 7.4+ com cURL, PDO MySQL, JSON, relógio correto, HTTPS de
   saída. Se SSH/PHP CLI não estiver disponível, solicitar alternativa ao DEVOPS.
   Copiar somente shopee-pilot.php para public_html/tech-finder/admin/ após
   conferir a versão instalada. O arquivo rejeita execução via navegador.
4. A partir desse diretório, executar **php shopee-pilot.php self-test**.
   Se falhar, parar. Executar **php shopee-pilot.php preview**. A consulta é
   somente leitura e usa productOfferV2 por quatro termos de hardware.
   O arquivo shopee-pilot-review.json é criado fora do webroot (600); até 20
   registros reais, sem completar com dados fictícios. Se houver prévia anterior,
   arquivar/renomear antes de executar de novo. Não há acesso ao banco na prévia.
5. Baixar a prévia pelo gerenciador privado e verificar marca/modelo, variantes,
   condição, reputação, preço mínimo/máximo, imagem e link de afiliado.
   Estoque e ficha técnica não são confirmados pela consulta. Não usar as
   ofertas em artigos ou na campanha até revisão/publicação autorizada.
6. Apenas depois da revisão e backup, executar explicitamente:
   **php shopee-pilot.php queue --confirm-backup-and-review**.
   A operação usa a tabela auxiliar tf_shopee_pilot e inclui até 20 pendências
   cumulativas na tf_link_inbox. Não publica produtos, não modifica preços
   existentes nem integrações Awin. Preços ficam na prévia/metadados: intervalo
   de variantes não é cotação de uma peça exata. Status pending.
   O lock é o mesmo da caixa de entrada e a gravação usa transação.
   Entradas duplicadas por shopId/itemId, URL exata e ID reconhecível em URL
   original são ignoradas. Links curtos antigos opacos que apontem ao mesmo
   item não podem ser identificados com certeza; revisão manual necessária.
   A prévia expira depois de 24h. Ao atingir 20, não inserir mais.
7. Conferir na caixa de entrada os registros Shopee. Não publicar pelo painel
   sem autorização. Se houver falha, interromper e comunicar; não executar
   novamente sem conferir o estado. Para remover pendências, usar procedimento
   de arquivamento do painel, mediante autorização; não apagar tabelas.

## Próximas fases (não implementadas)
- Enumerar feeds FULL via listItemFeeds e verificar os campos reais de columns
  e paginação de getItemFeedData; importar apenas categorias de tecnologia.
- DELTA diário com reconciliação FULL se houver lacunas; DELETE desativa oferta
  da Shopee, não apaga produto nem ofertas de outros comerciantes.
- Links com subIds mediante geração oficial, preservando offerLink.
- Relatórios conversionReport / validatedReport, paginação scrollId em 30s,
  deduplicação por conversão/pedido/item/variação, comissão estimada vs validada
  vs efetivamente paga. Não usar campos marcados To Be Removed.
- UI própria, somente após comparar as versões reais de ADMIN e DEVOPS.

## Testes
O self-test usa exemplo SHA256 da documentação e identificadores sintéticos
somente em memória; valida assinatura, URLs, faixa de preço e data de oferta.
Nenhuma credencial real ou resposta real foi incluída neste repositório.
No ambiente de preparação não há runtime PHP; executar php -l, self-test e
teste real na hospedagem antes de qualquer operação de gravação.
