# PLAN: Análise dos Logs da Maya (26/12/2026) — Correções, Multi-Pedidos e Mensagens Humanas

> **Data da Auditoria:** 27/12/2026 (analisando logs reais de produção de **26/12/2026** + madrugada de **27/12/2026** na VPS `189.24.3.4` / tenant `Sr & Sra Lucchese Pizzaria`)
> **Modo:** Planejamento (`/plan`) — nenhum arquivo de código foi alterado ainda.
> **Escopo:** `app/Services/OmnichannelAiService.php`, `app/Services/WhatsAppCatalogContextBuilder.php`, `app/Services/OrderReviewService.php`, `app/Services/OrderNotificationService.php`, `app/Http/Controllers/AiAgentsController.php`, `whatsapp-bridge/server.mjs` e suíte de testes `tests/Feature/`.

---

## 1. Diagnóstico Forense dos Logs de Ontem (26/12/2026)

### 1.1 Panorama Geral da Produção
- **Conversas ativas no WhatsApp (26–27/12):** `21` conversas registradas em `ai_conversations`.
- **Pedidos no dia:** `36` pedidos totais (`18` retirada, `15` salão/mesa, `2` delivery, `1` salão legado); apenas **2 pedidos fechados com sucesso via WhatsApp IA** (`#WNNVR` Joel Kras e `#YXKV9` Ali) + **1 pedido errado cancelado com PIN de supervisor** (`#ONT1Z` Ali) + **1 pedido extra que a Maya não conseguiu pegar e teve que ser lançado manualmente no PDV** (`#C9OCA` Ali).
- **Linha do tempo de deploy em 26/12:** O commit `f0839b0` foi publicado às `19:34 BRT` (`22:34 UTC`), corrigindo o bug do cliente **Adriano Luis Costa** (CONV #8, 19:24–19:30 BRT — separação por vírgula e quebras de linha). Todos os problemas listados abaixo ocorreram **após** o deploy ou permanecem 100% reproduzíveis no código atual (`HEAD a326bd3`).

### 1.2 Mapa dos 12 Problemas Reais Encontrados nos Logs

| # | Severidade | Evidência Real (Log 26/12) | Causa Raiz no Código |
|---|---|---|---|
| **1** | **CRÍTICA** | **Ali (CONV #13, 19:49–19:53 BRT):** Escolheu retirada (`"Eu retiro ai"`), depois disse `"Cartao"` e em seguida `"Pgto na retirada"`. A Maya manteve **`Cartão Online (Link Mercado Pago)`**, gerou o pedido errado **`#ONT1Z`** e o dono (**João Lucchese**) precisou cancelar com PIN de supervisor (`laravel-2026-12-26.log` 19:54:54). | 1) `OmnichannelAiService.php:1429` trava `payment_method = 'credit_card'` assim que lê `"cartao"`, mesmo em `delivery_type = 'pickup'` (onde "cartão" é ambíguo entre online e presencial).<br>2) `OmnichannelAiService.php:1391` (`$explicitPayOnPickup`) **não reconhece abreviações** (`pgto`, `pagto`, `pg`, `na retirada` sozinho, `no balcão`, `no crédito na retirada`). |
| **2** | **CRÍTICA** | **Ali (CONV #13, 19:51 e 19:59 BRT):** Perguntou **`"Quanto tempo?"`** duas vezes. Na 1ª recebeu o card de confirmação repetido; na 2ª (após já ter pedido!) recebeu tabela de preços: *"🍕 Nossas pizzas saem a partir de R$ 80,00..."*. | `OmnichannelAiService.php:880` (`$isPriceQuestion`) usa `|^quanto\b`, capturando **qualquer frase começando com "quanto"** (inclusive `"quanto tempo?"`, `"quanto demora?"`) como consulta de preço (`price_inquiry`). Além disso, `tryHandleExistingOrderOrComplaint()` não trata perguntas de tempo/previsão. |
| **3** | **CRÍTICA** | **Ali (CONV #13, 20:03–20:05 BRT) — Pedido Extra + Pizza do Dia:** 9 min após confirmar `#YXKV9`, mandou `"Posso pedir outra?"` → `"Uma pizza do dia tamanho grande"` → foto → `"Pagamento na retirada no crédito"`. A Maya não respondeu (travada em `human_takeover`) e, pior, o `draft_cart` provou que **`items` ficou `[]` (vazio)** — apenas `selected_size_id = Grande` foi salvo! O caixa precisou lançar `#C9OCA` no PDV. | 1) Produto no catálogo chama `Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)`. Em `OmnichannelAiService.php:987`, `str_contains()` exige o nome completo com parênteses; em `matchProductsByKeywords()` (`:3192`), palavras `< 4` chars (`"dia"`) e `"pizza"` são descartadas → **`"pizza do dia"` NUNCA dá match**.<br>2) Não existe fluxo dedicado para **pedido extra pós-fechamento** (`status = order_closed` recente). |
| **4** | **CRÍTICA** | **Multi-pedidos & Pedido Extra (Durante o Carrinho):** Se o cliente já escolheu 1 pizza e esqueceu e pediu outra (ou igual), o código **sobrescreve** em vez de **somar**. | 1) `OmnichannelAiService.php:1232`: quando o item extra tem o mesmo nome de um item já no carrinho (`"Mais uma grande de calabresa"`), faz `$cart['items'][$foundIdx]['quantity'] = $newItem['quantity']` (mantém `1` em vez de somar para `2`!).<br>2) `OmnichannelAiService.php:1214` (`$isAdditiveMessage`): faltam gatilhos naturais (`esqueci`, `bota`, `coloca`, `poe`, `manda`, `faltou`, `junto`, `alem disso`, `outra igual`, `mais uma dessa`), fazendo a regra de substituição (`:1240`) apagar a 1ª pizza.<br>3) `OmnichannelAiService.php:1187`: `matchProductsByKeywords` só roda quando `$matchedItems === [] && ! $anyMatchedFlavors` — ou seja, **pedir pizza + bebida na mesma mensagem ignora 100% a bebida**!<br>4) `OmnichannelAiService.php:3193`: `$stopWords` exclui `refrigerante`, `lata`, `litro`, `litros` → **`Refrigerante 2 Litros` e `Refrigerante Lata` ficam com 0 keywords** e nunca casam com `"coca 2L"`, `"guaraná"`, `"refri lata"`. |
| **5** | **ALTA** | **Ali (CONV #13, 19:54:20 BRT):** Respondeu **`"Sim retirar"`** para confirmar e a Maya repetiu o card inteiro; teve que digitar `"SIM CONFIRMAR PEDIDO"`. Antes, às 19:53:11, mandou `"Confirmo"` 4s após `"Sim"` e tomou `"Ops! Ainda não consegui anotar os itens no seu carrinho. 😅"`. | 1) `OmnichannelAiService.php:1469`: `$isShortYes` exige string inteira exata `^(sim|ok|...)$`, rejeitando `"sim retirar"`, `"sim pode mandar"`, `"sim, tudo certo"`.<br>2) Após fechar pedido (`order_closed`), não há debounce/reconhecimento de confirmação duplicada enviada em < 60s. |
| **6** | **ALTA** | **Antônio Luiz (CONV #3), Raafih (CONV #6), Emyy (CONV #10):** Perguntaram **`"Qual o valor do rodízio?"`** e **`"Valor da lacarte?"`**. Todos receberam a mesma resposta enlatada de preço de pizza delivery (`"a partir de R$ 80,00"`), sem responder se há rodízio ou como funciona o salão. | `$isPriceQuestion` (`:880`) intercepta `"valor do rodízio"` e `"valor da lacarte"` antes do LLM e dispara o template fixo `buildPriceInquiryReply()` (`:656`). |
| **7** | **ALTA** | **Textões, tom robótico e repetições (TODAS as conversas):** Respostas de `250` a `566` caracteres; repete nome completo do perfil (`"Adriano Luis Costa"`, `"Mauricio-oeste Marine"`, `"Berenice Bassa"`); repete `"na Sr & Sra Lucchese Pizzaria"` em quase toda mensagem; reenviou o link do cardápio **3 vezes seguidas** na CONV #10; ao cliente dizer `"Obrigado, fico no aguardo."` (Arthur, CONV #16), respondeu *"Boa noite, Arthur! Tudo bem por aí? Se quiser fazer um novo pedido..."* (218 chars); erro gramatical `"até 1 sabores"` (`:1731`); aviso de loja fechada com frase técnica entre parênteses (`"(O caixa ainda está fechado no momento...)"`). | Templates determinísticos verbosos em `OmnichannelAiService.php` (`:160`, `:1726`, `:1887`, `:2392`, `:2424`, `:3090`), falta de helper `firstName()`, falta de controle `menu_link_sent_at` no `draft_cart`, e system prompt do LLM (`:3511`) sem regras rígidas de concisão estilo WhatsApp humano. |
| **8** | **ALTA** | **Hainzenreder (CONV #18, 23:23 BRT):** Respondeu **`"5"`** à pesquisa de satisfação do pedido `#KSD58` (depois que a loja fechou por falta de luz) e recebeu o textão de 431 chars dizendo que a pizzaria estava fechada. | `OrderReviewService.php:129-135` busca `OrderReview` apenas por `$phone` e `$shortPhone`, **sem variante do 9º dígito brasileiro** (`5551980584528` vs `555180584528`). |
| **9** | **MÉDIA** | **Berenice (CONV #17, 22:00 BRT), Ali (CONV #13, 20:04 BRT), Kayser (CONV #20):** Imagens (comprovante PIX, print de Pizza do Dia) e áudios caem direto em `"Recebi sua imagem! 📷 Pode me escrever por texto o que você gostaria de pedir?"` mesmo com `GEMINI_API_KEY` ativa no servidor. | `whatsapp-bridge/server.mjs:517` não baixa `imageMsg` em base64, e `AiAgentsController.php:1126` ignora `media_base64` e chama `recordMediaFallback()` direto sem acionar `WhatsAppMediaTranscriptionService`. |
| **10** | **MÉDIA** | **Adriano (CONV #8) / Proteção de Endereço:** Se o cliente está em `awaiting = address` e lembra de pedir um item extra não reconhecido (ex.: `"esqueci uma coca 2L"`), o parser salva a frase inteira como **`delivery_address`**. | `OmnichannelAiService.php:1356` aceita qualquer texto `>= 6` chars como endereço quando `awaiting === 'address'` e `$matchedItems === []`. |
| **11** | **BAIXA (Infra)** | **`whatsapp-bridge.log`:** Desconexão `Stream Errored (ack)` a cada ~50 min seguida de `Unhandled promise rejection: bad-request` + 2 falhas de envio `bad-request`. | `whatsapp-bridge/server.mjs` — investigar ack/keepalive do Baileys e capturar rejeições no `sendPresenceUpdate`/envio. |
| **12** | **BAIXA (Colateral)** | **`laravel-2026-12-26.log`:** ~95% do log são warnings `Broadcast failed ... Pusher error: 403 Forbidden (nginx/1.30.4)`. | Configuração Reverb/Nginx na VPS (fora do escopo da Maya, mas recomendado revisar para limpar os logs de produção). |

---

## 2. Decisões Confirmadas pelo Usuário (Socratic Gate Resolvido)

1. **Rodízio vs. À la carte:** **Apenas à la carte** (não há rodízio).
2. **Tempo de preparo:** **A partir de 30 min** (retirada), **calculado dinamicamente conforme os pedidos ativos na fila da cozinha** (e somando demanda alta / tempo de entrega quando for tele-entrega).
3. **Pedido extra pós-fechamento:** **Sim** — gerar um **novo pedido separado** reaproveitando modalidade/endereço para ir junto na cozinha sem alterar o ticket já impresso.
4. **Leitura de áudio e imagem via Gemini no Bridge:** **Sim** — ativar nesta entrega.

---

## 3. Arquitetura da Solução (4 Pilares)

### Pilar 1 — Correção Cirúrgica dos Bugs de Pagamento, Tempo, Confirmação e Cardápio

1. **Pagamento na Retirada & Desambiguação de `"Cartão"` (`OmnichannelAiService.php`)**:
   - Expandir `$explicitPayOnPickup` para reconhecer abreviações e frases naturais brasileiras:
     - `pgto`, `pagto`, `pg`, `pago`, `pagar`, `pagamento` + `na retirada` / `no balcao` / `ai` / `presencial` / `na hora`
     - `cartao/credito/debito` + `na retirada` / `no balcao` / `ai` / `presencial`
     - Em `delivery_type === 'pickup'`, respostas diretas como `"na retirada"`, `"no balcao"`, `"aqui na retirada"`, `"pago ai"`, `"pgto retirada"`, `"no credito na retirada"`, `"no debito na retirada"`.
   - **Cartão ambíguo em `pickup`**: quando `delivery_type === 'pickup'` e o cliente escreve apenas `"cartao"`, `"credito"` ou `"debito"` (sem dizer `"online"`/`"link"` e sem dizer `"na retirada"`/`"balcao"`), **NÃO marcar** `payment_method = 'credit_card'` ainda! Definir `$actionNote = 'clarify_pickup_card_mode'` e manter `awaiting = 'payment_method'` perguntando em 1 linha:
     - *"Vai passar o cartão aqui na retirada ou prefere o link pra pagar online?"*
   - Se o cliente disser `"online"` / `"link"` / `"pelo link"` / `"agora"` enquanto `awaiting = 'payment_method'`, aí sim selecionar `credit_card`.

2. **Separar `"Quanto tempo?"` de `"Quanto custa?"` (`OmnichannelAiService.php`)**:
   - Remover o perigoso `|^quanto\b` de `$isPriceQuestion`! Exigir contexto financeiro explícito (`quanto custa|quanto fica|quanto e|quanto da|quanto sai|quanto ta|quanto esta|valor|preco|quanto\s*\?*$`), **excluindo explicitamente** `\b(tempo|demora|minutos?|horas?|previsao|espera|chega|fica pronto|fica pronta)\b`.
   - Criar intent dedicado `ask_wait_time` (tanto com carrinho vazio, carrinho em montagem, quanto com pedido já criado via `last_order_id`):
     - Se há pedido ativo recente (`pending`/`accepted`/`preparing`): informa status real + tempo estimado de forma curta e humana (ex.: *"Seu pedido #YXKV9 já tá na cozinha! Pra retirada costuma levar uns 30 a 40 min — assim que sair do forno te aviso aqui 🍕"*).
     - Se está montando o pedido (ex.: Ali às 19:51 antes de confirmar): responde o tempo estimado **primeiro** e, na linha abaixo, pergunta curtinho se pode confirmar (sem cuspir o card gigante de novo!).

3. **Confirmação Flexível + Proteção contra Duplo `"Sim"` / `"Confirmo"` (`OmnichannelAiService.php`)**:
   - Ampliar `$isShortYes` / confirmação quando `awaiting === 'confirm_order'`:
     - Aceitar `"sim retirar"`, `"sim pode mandar"`, `"sim, tudo certo"`, `"isso, pode fechar"`, `"pode confirmar"`, `"tudo certo"`, `"manda ver"`, `"bora"`, `"fechou"`, `"show pode mandar"` (qualquer frase que comece com `sim|isso|pode|beleza|blz|perfeito|tudo certo|confirmo` e **não** contenha negação `nao|mas|so que|espera|troca|muda|esqueci|mais uma|outra` nem novos itens!).
   - **Proteção pós-fechamento (< 90s)**: se o carrinho estiver vazio, o cliente mandar `"confirmo"` / `"sim"` / `"ok"` / `"obrigado(a)"`, e `last_order_id` tiver sido criado há menos de 2 minutos (ou estiver ativo hoje):
     - Nunca responder `"Ops! Ainda não consegui anotar os itens no seu carrinho"`.
     - Responder naturalmente: *"Já tá anotado sim, [Nome]! Seu pedido #XXXX já tá encaminhado 🍕"*.

4. **Catálogo: `Pizza do Dia` + Aliases de Bebidas + Bebidas junto com Pizza (`OmnichannelAiService.php` & `WhatsAppCatalogContextBuilder.php`)**:
   - **Match de produto promocional com parênteses**: ao normalizar nomes de `Product`, gerar além do nome completo o **prefixo curto antes de `(`** (ex.: `Pizza do Dia (Calabresa, Mussarela e Frango c/ Catupiry)` → alias `"pizza do dia"`). Se o cliente escrever `"Uma pizza do dia tamanho grande"`, dá match direto no produto `Pizza do Dia` (R$ 80,00) e **não** entra no parser de sabores de pizza!
   - **Match inteligente de bebidas**:
     - Criar tabela de sinônimos/famílias de bebida (`coca|coca cola|guarana|fanta|sprite|pepsi|refri|refrigerante` → família `refrigerante`; `cerveja|heineken|skol|brahma|budweiser|stella|chopp` → família `cerveja`; `agua|agua mineral|agua com gas|agua sem gas` → família `agua`; `suco|del valle|uva|laranja` → família `suco`).
     - Identificar modificadores de tamanho/embalagem (`lata`, `latao`, `600ml`/`600`, `2 litros`/`2l`/`2 l`/`dois litros`, `long neck`, `integral`, `com gas`/`sem gas`).
     - **Desambiguação curta (`pending_product_choice`)**: se o cliente pedir `"um refri"` ou `"uma cerveja"` sem tamanho e a loja tiver múltiplas opções ativas (`Lata`, `600ml`, `2 Litros`), perguntar em 1 linha qual tamanho prefere; se especificar `"coca 2L"` ou `"refri lata"`, já adicionar direto (preservando a marca como observação, ex.: `notes: "Coca-Cola"`!).
     - **Executar match de produtos/bebidas MESMO quando a mensagem também contém pizzas** (removendo o bloqueio `! $anyMatchedFlavors && $matchedItems === []` na linha 1187, rodando sobre o trecho residual da mensagem após extrair pizzas/sabores!).

5. **Perguntas sobre Rodízio / Salão / À la carte (`OmnichannelAiService.php`)**:
   - Excluir `\b(rodizio|a la carte|alacarte|lacarte|salao|mesa|comer ai|comer no local|reserva)\b` de `$isPriceQuestion` determinístico, deixando passar para o LLM enriquecido com a política real de salão/cardápio da loja (ou resposta curta dedicada caso não haja LLM).

6. **Avaliação `1–5` com Variante de 9º Dígito (`OrderReviewService.php`)**:
   - Em `tryConsumeIncomingReviewReply()`, buscar `OrderReview` usando todas as variantes brasileiras de telefone (13 dígitos `55DD9XXXXXXXX`, 12 dígitos `55DDXXXXXXXX`, 11 dígitos `DD9XXXXXXXX`, 10 dígitos `DDXXXXXXXX`) + fallback por `conversation->last_order_id`. Assim, `"5"` enviado mesmo após fechar a loja é sempre reconhecido como avaliação!

---

### Pilar 2 — Multi-Pedidos & Pedido Extra (Antes, Durante e Depois do Fechamento)

> Requisito explícito do usuário: *"ela precisa conseguir pegar varios pedidos mesmo se o cliente ja escolheu uma e esqueceu e pediu outra ela precisa entender e conseguir pegar o pedido extra"*

1. **Corrigir Soma de Quantidades vs. Substituição (`OmnichannelAiService.php:1214-1255`)**:
   - Ampliar `$isAdditiveMessage` com vocabulário real de WhatsApp:
     ```
     mais uma | mais um | mais 1 | mais 2 | outra | outro | tambem | tb | tbm |
     esqueci | faltou | adiciona | adicionar | acrescenta | acrescentar | inclui | incluir |
     bota | coloca | poe | mandar junto | manda junto | manda mais | quero mais |
     vou querer mais | aproveita | alem disso | segunda | terceira | e uma | e um | e 1 |
     e mais | pedido extra | pedir outra | pedir outro | pedir mais
     ```
   - **Corrigir Bug de Soma de Item Idêntico (`:1230`)**:
     - Quando `$foundIdx !== null` (mesmo item já está no carrinho):
       - Se `$isAdditiveMessage` for `true` (ou cliente mandou quantidade explícita com intenção aditiva, ou carrinho já estava em etapa avançada `delivery_type`/`address`/`payment_method`/`confirm_order`), **SOMAR**:
         `$cart['items'][$foundIdx]['quantity'] += $newItem['quantity']`!
       - Só manter/substituir quantidade quando for claramente uma correção/repetição (`$isCorrectionMessage` ou restatement sem gatilho aditivo).
   - **Suporte a `"mais uma igual"` / `"outra dessa"` / `"duplica"` / `"faz 2"`**:
     - Novo detector antes da etapa 3a: se `! empty($cart['items'])` e o cliente escrever `"mais uma igual"`, `"outra igual"`, `"outra dessa"`, `"duplica"`, `"faz duas dessa"`, `"quero duas dessa"`, clonar/incrementar `+1` no último item (ou última pizza) do carrinho e confirmar de forma curta!
   - **Restringir a Substituição In-Place (`:1240`)**:
     - Só substituir `$cart['items'][0]` quando `$isCorrectionMessage === true` **OU** quando o cliente claramente reenvia a **mesma pizza corrigindo sabores** (ex.: Adriano reenviando os 3 sabores que ela tinha juntado errado) **E** NÃO há nenhum gatilho aditivo (`! $isAdditiveMessage`) **E** o cliente ainda não avançou para `payment_method`/`confirm_order`.
     - Se o cliente já está em `delivery_type`, `address`, `payment_method` ou `confirm_order` e menciona outra pizza/bebida, o padrão passa a ser **ADICIONAR** ao carrinho (nunca apagar o item anterior!).

2. **Preservar Progresso ao Adicionar Item Extra no Meio do Fluxo**:
   - Se o cliente já escolheu `delivery_type` (ex.: `pickup`), `address` e/ou `payment_method` (ex.: `pay_on_pickup`), e esquece + pede mais uma pizza ou bebida:
     - **Se o item extra já vem completo** (ex.: `"Esqueci, bota uma broto de calabresa"` ou `"Coloca uma coca 2L"`): adiciona ao carrinho, recalcula subtotal/total, mantém `delivery_type`, `address` e `payment_method` intactos e já devolve a confirmação atualizada curta!
     - **Se o item extra precisa de tamanho ou sabor** (ex.: `"Esqueci, quero mais uma de chocolate com morango"`): guarda em `pending_pizzas` / `pending_flavor_choice` **sem tocar nos itens já anotados nem na entrega/pagamento**, pergunta apenas o detalhe faltante (*"A de chocolate com morango é Preto ou Branco? E qual tamanho, Broto ou Grande?"*), e assim que responder, soma ao carrinho e retoma direto onde parou!
   - **Proteger `awaiting === 'address'` (`:1356`)**:
     - Nunca capturar como endereço mensagens que contenham sinais de item/pedido extra (`esqueci`, `pizza`, `broto`, `grande`, `coca`, `refri`, `agua`, `suco`, `cerveja`, `borda`, `mais uma`, `outra`, `sabor`) ou perguntas (`?`).

3. **Fluxo Dedicado para 2º Pedido / Pedido Extra Pós-Fechamento (`status === 'order_closed'`)**:
   - Quando `convertConversationToOrderWithPayment()` encerra um pedido, salvar no `draft_cart` um snapshot leve `last_closed_context`:
     ```php
     'last_closed_context' => [
         'order_id' => $order->id,
         'short_code' => $order->short_code,
         'closed_at' => now()->toIso8601String(),
         'delivery_type' => $deliveryType,
         'delivery_address' => $deliveryType === 'delivery' ? $deliveryAddress : null,
         'neighborhood_id' => $deliveryType === 'delivery' ? $neighborhoodId : null,
         'neighborhood_name' => $deliveryType === 'delivery' ? $neighborhoodName : null,
         'delivery_fee' => $deliveryFee,
         'payment_method' => $paymentMethod,
     ]
     ```
   - Se o cliente voltar em até **60 minutos** dizendo:
     - `"Posso pedir outra?"` / `"Esqueci de pedir mais uma"` / `"Quero pedir outro"`:
       - Muda `status` de `order_closed` para `bot_attending`, abre o novo rascunho e responde curtinho: *"Claro, [PrimeiroNome]! Pode mandar qual pizza ou bebida você quer que eu já lanço um pedido extra pra você 🍕"*.
     - Ou já mandar o item direto (`"Esqueci, manda uma pizza do dia grande"` / `"Bota mais uma broto de chocolate"`):
       - Adiciona o item no novo carrinho, volta `status` para `bot_attending`.
       - Se o pedido anterior foi **Retirada** ou **Entrega com endereço já salvo**, pergunta de forma natural e rápida sem burocracia (ex.: *"Anotei 1x Pizza do Dia (R$ 80,00)! Vai ser pra retirada no balcão também? E qual pagamento?"* — e se o cliente já informou pagamento na mensagem, como `"Pagamento na retirada no crédito"`, já vai direto pra confirmação curta!).
       - Na confirmação do pedido extra, gera um **novo `Order`** limpo (novo `#SHORT_CODE`) e avisa com clareza que o pedido extra entrou na cozinha!

4. **Revisão da Janela de `human_takeover` em Pedidos Extras (`AiAgentsController.php` / `OmnichannelAiService.php`)**:
   - Hoje, qualquer mensagem manual enviada do celular trava a Maya por 30 minutos (`markHumanTakeoverFromPhone($conversation, 30)`). No caso da Ali (CONV #13), a equipe provavelmente respondeu `"uns 30 min"` no celular às 20:00, e às 20:03 quando ela tentou pedir outra pizza, a Maya estava **muda**.
   - **Proposta**: Reduzir o tempo padrão de pausa automática via celular de `30 min` para **`15 min`** (configurável em `StoreSetting` se desejado), mantendo a pausa manual explícita pelo painel intacta; e **registrar a mensagem do atendente** (`sender = 'agent'`) no histórico de `ai_messages` quando vier do celular (`server.mjs` já envia `text`), para que quando a Maya retomar, ela tenha contexto real do que o humano falou!

---

### Pilar 3 — Mensagens Mais Humanas, Naturais e Curtas (Anti-Textão)

#### Regras de Ouro de Copy da Maya
1. **Primeiro nome apenas**: criar helper `firstName(?string $name): string` — `"Adriano Luis Costa"` → `"Adriano"`, `"Berenice Bassa"` → `"Berenice"`, `"Mauricio-oeste Marine"` → `"Mauricio"`, nomes suspeitos/emojis (`~emyy`, `Raafih 💋`, `Hainzenreder 🍺🍺🍺`) → sem nome.
2. **Parar de repetir o nome completo da pizzaria em toda mensagem**: mencionar `"Sr & Sra Lucchese"` apenas na 1ª saudação e na confirmação final do pedido criado (nunca em cada turno intermediário).
3. **Link do cardápio no máximo 1x por sessão (a cada 6h)** — salvar `menu_link_sent_at` no `draft_cart` e só reenviar se o cliente pedir explicitamente `"cardápio"` / `"link"` / `"sabores"`.
4. **Tamanho alvo por resposta**:
   - Respostas conversacionais / perguntas simples: **1 a 3 linhas** (`≤ 160` caracteres).
   - Resumo de carrinho / opções de pagamento / confirmação: **compacto** (`≤ 260` caracteres), sem repetir o resumo completo em duas telas seguidas sem necessidade.
5. **Respostas curtas a agradecimentos / confirmações passivas** (`"Obrigado"`, `"Obrigada"`, `"Ok"`, `"Blz"`, `"Valeu"`, `"Fico no aguardo"`):
   - Se há pedido recente/em andamento: responder em 1 linha calorosa (*"Por nada, Arthur! Assim que sair do forno te aviso por aqui 🍕"* ou *"Combinado! Qualquer coisa é só chamar 😊"*), **nunca** dar `"Boa noite!"` de novo nem empurrar o link do cardápio!
6. **Correção gramatical & clareza**:
   - `"até 1 sabor"` (singular) vs `"até 3 sabores"` (plural) em `OmnichannelAiService.php:1731`.
   - Loja fechada sem texto técnico de sistema entre parênteses: trocar `"(O caixa ainda está fechado no momento. Aguarde a abertura para fazer seu pedido online.)"` por linguagem natural (*"Oi João! Ainda não abrimos por aqui hoje 😊 Nosso horário é de Qui a Dom a partir das 19h30. Se quiser já ir olhando os sabores: <link>"*).

#### Exemplos Reais (Antes vs. Depois)

| Momento | ANTES (Logs de Ontem — Robótico / Textão) | DEPOIS (Natural / Humano / Curto) |
|---|---|---|
| **1º "Oi"** | `Olá, Antônio Luiz! Seja muito bem-vindo à Sr & Sra Lucchese Pizzaria! 🍕\n\nAqui está nosso Cardápio Digital — você pode pedir sozinho(a) por lá ou montar direto aqui no WhatsApp:\nhttps://...\n\nComo posso te ajudar hoje?` *(249 chars)* | `Oi Antônio! Tudo bem? 🍕\nPode pedir direto por aqui ou olhar nosso cardápio: https://www.pedidofeito.tech/sresralucchese\nO que vai querer hoje?` *(146 chars)* |
| **Pediu sabor sem tamanho** | `Anotei o sabor *Milho*! 🍕\nQual *tamanho* você prefere?\n\n*1* — Broto (6 fatias, até 1 sabores)\n*2* — Grande (12 fatias, até 3 sabores)\n\nResponda com o número ou o nome do tamanho (ex.: *Grande*).` *(195 chars)* | `Anotei *Milho*! 🍕 Vai querer *Broto* (6 fatias) ou *Grande* (12 fatias)?` *(73 chars)* |
| **Escolheu retirada → pagamento** | `Resumo atual do seu pedido na *Sr & Sra Lucchese Pizzaria*:\n\n• 1x *Pizza Broto (Milho)* — R$ 47,50\n• Retirada no Balcão — R$ 0,00\n*Total: R$ 47,50*\n\n📍 Retirada no Balcão\n\n💳 *Como prefere pagar?*\n*1* — PIX Online (envio link + Copia e Cola)\n*2* — Cartão Online (link Mercado Pago)\n*3* — Pagamento na Retirada (Cartão, PIX ou Dinheiro no balcão)` *(370 chars)* | `Fechado, retirada no balcão! (*R$ 47,50*)\n\nComo prefere pagar?\n*1* — PIX online\n*2* — Cartão online\n*3* — Na retirada (cartão, PIX ou dinheiro)` *(145 chars)* |
| **Confirmação final** | `📋 *Confira seu pedido na Sr & Sra Lucchese Pizzaria antes de confirmar:*\n\n• 1x *Pizza Broto (Milho)* — R$ 47,50\n• Retirada no Balcão — R$ 0,00\n*Total: R$ 47,50*\n\n📍 *Entrega/Local:* Retirada no Balcão\n💳 *Pagamento:* Pagamento na Retirada (Presencial no Balcão)\n\nEstá tudo certinho? Responda *SIM* (ou *CONFIRMAR PEDIDO*) para eu lançar seu pedido agora!` *(355 chars)* | `Confere pra mim antes de ir pro forno:\n• 1x Broto *Milho* — R$ 47,50\n📍 Retirada no balcão · 💳 Pagar na retirada\n*Total: R$ 47,50*\n\nPosso confirmar?` *(149 chars)* |
| **Cliente diz `"Obrigado, fico no aguardo."`** | `Boa noite, Arthur! Tudo bem por aí?\n\nSe precisar de mais alguma coisa ou quiser fazer um novo pedido, é só me chamar por aqui ou dar uma olhada no nosso cardápio digital: https://... 🍕` *(218 chars)* | `Por nada, Arthur! Assim que sair do forno te aviso por aqui 🍕` *(62 chars)* |
| **Cliente pergunta `"Quanto tempo?"` após pedir** | `🍕 Nossas pizzas saem a partir de *R$ 80,00* conforme o tamanho e sabor escolhido...` *(318 chars — ERRADO!)* | `Seu pedido *#YXKV9* já tá na fila da cozinha! Pra retirada leva em média *30 a 40 min* — te aviso assim que ficar pronto 🍕` *(123 chars)* |
| **Cliente diz `"Esqueci, quero mais uma de calabresa"`** | *(Sobrescrevia ou perguntava confuso)* | `Sem problema! Anotei também *Calabresa* — vai ser *Broto* ou *Grande*?` *(70 chars)* |

#### Refatoração do System Prompt do LLM (`callExternalLlmViaGateway`, `:3511`)
- Reduzir `maxTokens` de `280` → `180`.
- Injetar o primeiro nome do cliente + se o link do cardápio já foi enviado (`menu_link_sent_at`).
- Injetar contexto de `last_order` (se houver pedido ativo nos últimos 90 min, com `#short_code` e status) para que respostas a `"obrigado"`, `"ok"`, `"quanto tempo"` sejam 100% situacionais.
- Adicionar 4 exemplos curtos (few-shot) de tom natural de atendente gaúcha/brasileira simpática de pizzaria (sem formalidade excessiva, sem repetir nome da pizzaria, 1–3 linhas).
- Proibir explicitamente: repetir resumo já mostrado, repetir saudação após turno 1, mandar link do cardápio mais de 1x sem ser solicitado, usar bullet list gigante em conversa simples.

---

### Pilar 4 — Mídia no Bridge (Áudio + Imagem) & Estabilidade Operacional

1. **Áudio e Imagem via WhatsApp Bridge (`whatsapp-bridge/server.mjs` + `AiAgentsController.php`)**:
   - Em `whatsapp-bridge/server.mjs:517`: baixar também `imageMsg` em base64 (limitado a `MAX_MEDIA_BYTES`, ex.: `4 MB`) da mesma forma que já faz para `audioMsg`.
   - Em `AiAgentsController.php:1126`: quando `media_base64` chegar no webhook, passar para `WhatsAppMediaTranscriptionService::processInlineBase64Media()` (novo método reutilizando a chamada Gemini já existente em `WhatsAppMediaTranscriptionService.php`):
     - **Áudio** → transcreve o pedido falado e alimenta `processIncomingMessage()` normalmente!
     - **Imagem** → identifica se é: (a) **comprovante PIX** (se houver pedido recente, agradece naturalmente: *"Recebi o comprovante! Assim que o banco confirmar o PIX aqui, já entra direto na cozinha 👍"*), (b) **print de cardápio/pizza** (extrai o item mencionado e alimenta o fluxo de pedido!), ou (c) **outra imagem** (responde curto e natural pedindo para confirmar por texto).
2. **Estabilidade do WhatsApp Bridge (`whatsapp-bridge/server.mjs`)**:
   - Investigar e blindar os `Unhandled promise rejection: bad-request` que acontecem 5–60s após cada reconexão `Stream Errored (ack)` (provavelmente `sendPresenceUpdate` ou `onWhatsApp` ou ack de mensagem antiga sem `.catch()`).
3. **Item Colateral (Fora do escopo direto da Maya, registrar para follow-up)**:
   - Verificar regra Nginx/Reverb causando `403 Forbidden` nos broadcasts (`laravel-2026-12-26.log`).

---

## 4. Plano de Execução — Task Breakdown & Agent Assignments

| Fase | Tarefa | Arquivos Alvo | Agente Recomendado |
|---|---|---|---|
| **Fase 1** | **Bugs Críticos de Ontem (Pagamento, Tempo, Confirmação, Review, Rodízio)**<br>- Expandir `$explicitPayOnPickup` (`pgto`, `pagto`, `na retirada`, `crédito/débito na retirada`)<br>- Desambiguar `"cartão"` quando `delivery_type === 'pickup'` (não travar `credit_card`)<br>- Remover `|^quanto\b` de `$isPriceQuestion`; criar `ask_wait_time` (com e sem pedido ativo)<br>- Flexibilizar confirmação (`"sim retirar"`, `"pode mandar"`) + proteção contra duplo `"confirmo"` pós-fechamento<br>- Excluir `rodízio` / `à la carte` de `$isPriceQuestion`<br>- Corrigir `OrderReviewService` para casar variante com/sem 9º dígito | `app/Services/OmnichannelAiService.php`<br>`app/Services/OrderReviewService.php` | `tdd-guide` + `backend-specialist` |
| **Fase 2** | **Catálogo (`Pizza do Dia` + Bebidas) & Motor de Multi-Pedidos / Pedido Extra**<br>- Alias de produto promocional sem parênteses (`Pizza do Dia`)<br>- Matcher inteligente de bebidas (famílias + volumes + `pending_product_choice`) rodando também junto com pizzas<br>- Corrigir soma `+=` de itens idênticos em mensagens aditivas<br>- Ampliar `$isAdditiveMessage` (`esqueci`, `bota`, `coloca`, `mais uma`, `outra igual`, etc.)<br>- Implementar `"mais uma igual"` / `"outra dessa"`<br>- Restringir substituição in-place para nunca apagar pizza anterior quando pedido está avançado<br>- Proteger `awaiting === 'address'` contra captura de item extra como endereço<br>- Implementar `last_closed_context` para **2º pedido pós-fechamento** natural<br>- Ajustar janela de `human_takeover` via telefone (15 min) + salvar texto do atendente humano em `ai_messages` | `app/Services/OmnichannelAiService.php`<br>`app/Services/WhatsAppCatalogContextBuilder.php`<br>`app/Http/Controllers/AiAgentsController.php` | `tdd-guide` + `backend-specialist` |
| **Fase 3** | **Humanização & Mensagens Curtas (Anti-Textão)**<br>- Helper `firstName()` em todas as mensagens<br>- Controle `menu_link_sent_at` (não reenviar link repetidamente)<br>- Reescrever templates determinísticos (saudação, tamanho, escolha de sabor, retirada/entrega, pagamento, confirmação, pedido confirmado, loja fechada, agradecimento/ok)<br>- Corrigir `"1 sabor"` vs `"3 sabores"`<br>- Refatorar system prompt do LLM (`callExternalLlmViaGateway`) com `maxTokens: 180`, contexto de `last_order`, e few-shot natural curto<br>- Revisar templates de `OrderNotificationService.php` para ficarem igualmente leves e naturais | `app/Services/OmnichannelAiService.php`<br>`app/Services/OrderNotificationService.php` | `backend-specialist` |
| **Fase 4** | **Mídia no Bridge (Áudio + Imagem) & Hardening**<br>- Baixar `imageMsg` em base64 no `whatsapp-bridge/server.mjs`<br>- Processar `media_base64` (áudio e imagem) via Gemini em `WhatsAppMediaTranscriptionService` + `AiAgentsController`<br>- Envolver chamadas assíncronas soltas no `whatsapp-bridge/server.mjs` para eliminar `Unhandled promise rejection: bad-request` | `whatsapp-bridge/server.mjs`<br>`app/Services/WhatsAppMediaTranscriptionService.php`<br>`app/Http/Controllers/AiAgentsController.php` | `backend-specialist` |
| **Fase 5** | **Testes Automatizados, Revisão de Código & Auditoria**<br>- Criar suíte `tests/Feature/MayaDec26LogRegressionTest.php` reproduzindo 100% dos cenários reais de ontem + novos cenários de pedido extra + asserções de concisão/humanização<br>- Atualizar eventuais asserções legadas de texto longo em `WhatsAppOrderAndPaymentFlowTest` e `WhatsAppSaturdayFixesAndTrackingTest` (preservando 100% das garantias de negócio)<br>- Rodar `code-reviewer` nas alterações | `tests/Feature/MayaDec26LogRegressionTest.php`<br>`tests/Feature/WhatsAppSaturdayFixesAndTrackingTest.php`<br>`tests/Feature/WhatsAppOrderAndPaymentFlowTest.php` | `tdd-guide` + `code-reviewer` |

---

## 5. Phase X — Verification Checklist & Matriz de Testes Obrigatórios

### 5.1 Matriz de Testes Automatizados (PHPUnit) — Todos Obrigatórios Antes do Deploy
- [ ] **Caso Ali #1 (`Pgto na retirada`):** `Queria uma pizza de milho` → `Broto` → `Eu retiro ai` → `Cartao` (deve perguntar online vs na retirada, **NÃO** travar `credit_card`!) → `Pgto na retirada` (deve selecionar `pay_on_pickup`, **NUNCA** `Cartão Online`!) → `Sim retirar` (deve confirmar o pedido imediatamente!).
- [ ] **Caso Ali #2 (`Quanto tempo?`):** Perguntar `"Quanto tempo?"` (a) durante o carrinho e (b) 5 min após fechar `#YXKV9` → responde tempo estimado real, **NUNCA** tabela de preços `"a partir de R$ 80,00"`.
- [ ] **Caso Ali #3 (`Confirmo` duplicado):** Mandar `"Sim"` e 4s depois `"Confirmo"` → não exibe `"Ops! Ainda não consegui anotar os itens"`; confirma que o pedido já foi registrado.
- [ ] **Caso Ali #4 (Pedido Extra Pós-Fechamento + `Pizza do Dia`):** Após fechar `#YXKV9`, mandar `"Posso pedir outra?"` → `"Uma pizza do dia tamanho grande"` → `"Pagamento na retirada no crédito"` → `"Sim"` → reconhece produto `Pizza do Dia` (R$ 80,00), sugere/reaproveita retirada, grava `pay_on_pickup`, cria **2º pedido** com sucesso!
- [ ] **Pedido Extra Durante o Carrinho (Sabor Diferente):** Já escolheu `1x Grande Calabresa` + `Retirada` + `PIX` (em `confirm_order`) → diz `"Esqueci, bota mais uma broto de milho"` → carrinho passa a ter **2 itens**, preserva `Retirada` + `PIX`, atualiza total.
- [ ] **Pedido Extra Durante o Carrinho (Mesmo Sabor / "Mais uma igual"):** Já tem `1x Grande Calabresa` → diz `"Esqueci, quero mais uma grande de calabresa"` (ou `"mais uma igual"`) → quantidade soma para **`2x`** (nunca sobrescreve para `1x`!).
- [ ] **Pedido Extra Sem Tamanho no Meio do Fluxo:** Já tem `1x Grande Calabresa` + `Retirada` → diz `"Esqueci, quero mais uma de milho"` → pergunta só o tamanho da de milho → cliente responde `"Broto"` → soma ao carrinho mantendo a 1ª pizza e a retirada intactas.
- [ ] **Pizza + Bebida na Mesma Mensagem & Bebida Extra:** `"Quero 1 grande de calabresa e 1 coca 2L"` → adiciona ambos; `"Esqueci, coloca um refri lata"` → adiciona `Refrigerante Lata`; `"Um refri"` → pergunta qual tamanho (`Lata`, `600ml` ou `2 Litros`) sem despejar todos no carrinho.
- [ ] **Proteção de Endereço:** Em `awaiting = address`, cliente escreve `"Esqueci uma coca 2L"` → **NÃO** salva como `delivery_address`; adiciona o item e pede o endereço novamente.
- [ ] **Rodízio / À la carte (`CONV #3, #6, #10`):** `"Qual o valor do rodízio?"` → não cai no template de preço de delivery.
- [ ] **Avaliação com 9º Dígito (`CONV #18`):** `OrderReview` salvo com `5551980584528` + cliente responde `"5"` de `555180584528` (mesmo com loja fechada!) → consome avaliação e agradece, **NUNCA** responde `"Loja fechada"`.
- [ ] **Humanização & Anti-Textão:**
  - Nenhuma mensagem determinística de saudação/tamanho/pagamento/confirmação excede os limites de concisão definidos.
  - Link do cardápio não é repetido 2x em turnos consecutivos sem solicitação.
  - Usa primeiro nome (`"Adriano"`, não `"Adriano Luis Costa"`).
  - Resposta a `"Obrigado, fico no aguardo."` pós-pedido é curta e contextual (sem `"Boa noite!"` repetido).
  - Zero ocorrências de `"1 sabores"` (singular correto `"1 sabor"`).
- [ ] **Regressão completa**: `php artisan test --filter="WhatsApp|Maya|UnavailablePizzaFlavor"` 100% verde (0 falhas).

### 5.2 Checklist Pré-Deploy (Obrigatório conforme `AGENTS.md`)
- [ ] Conferir `git worktree list`, `git branch -vv`, `git log --all --oneline -n 15 --graph` e `git branch --no-merged HEAD`.
- [ ] Verificar na VPS (`ssh root@189.24.3.4`) se há commits/arquivos mais recentes antes de publicar.
- [ ] Rodar suíte de testes pós-merge e só então fazer deploy + reiniciar `pedido-feito-whatsapp` (se houver alteração em `whatsapp-bridge/server.mjs`) e `pedido-feito-queue`.
- [ ] Monitorar 5–10 conversas reais no próximo plantão para confirmar conversão e naturalidade.
