# Coexy — Especificação de Integração (WhatsApp Cloud API Relay)

## Regra Fundamental
O **Coexy** atua como relay transparente para a **WhatsApp Cloud API da Meta**:
1. **Base URL Meta Proxy:** substitua `https://graph.facebook.com/v23.0/` por `https://api.coexy.com.br/functions/v1/meta-proxy/`
2. **Header de Envio:** `Authorization: Bearer <channel_token>` (nunca usar `COEXY_API_KEY` no `/meta-proxy`)
3. **Management API (`/api/*`):** usa header `x-api-key: <COEXY_API_KEY>` em `https://api.coexy.com.br/functions/v1/api`

---

## Anti-Patterns Obrigatórios a Evitar
- Nunca inventar endpoints próprios de envio no Coexy — usar sempre `POST /meta-proxy/{phone_number_id}/messages` com body nativo da Meta (`messaging_product: "whatsapp"`).
- Nunca chamar `/meta-proxy` ou `/api` direto do frontend React — todas as chamadas ocorrem exclusivamente no backend Laravel (`WhatsAppDispatchService`).
- Nunca misturar `COEXY_API_KEY` com `channel_token`.
- Nunca recriar o canal caso receba `503 CHANNEL_DISCONNECTED` — apenas reconectar via `connect_url`.
- Nunca expor `COEXY_API_KEY`, `channel_token` ou `COEXY_HMAC_SECRET` no frontend ou repositório Git (usar `.env` / banco criptografado de servidor).

---

## Variáveis de Ambiente no Backend Laravel (`.env`)

```env
COEXY_BASE_URL=https://api.coexy.com.br/functions/v1
COEXY_META_PROXY_URL=https://api.coexy.com.br/functions/v1/meta-proxy
COEXY_API_KEY=
COEXY_CHANNEL_TOKEN=
COEXY_PHONE_NUMBER_ID=
COEXY_WABA_ID=
COEXY_HMAC_SECRET=
```

No painel administrativo (`/settings` → Integrações), os mesmos parâmetros também podem ser vinculados em:
- `whatsapp_gateway_url`: `https://api.coexy.com.br/functions/v1/meta-proxy`
- `whatsapp_gateway_instance`: `{phone_number_id}`
- `whatsapp_gateway_token`: `{channel_token}`

---

## 1. Envio de Mensagens (`POST /meta-proxy/{phone_number_id}/messages`)

### Texto livre (dentro da janela de 24h aberta pelo cliente)
```json
{
  "messaging_product": "whatsapp",
  "to": "5551999999999",
  "type": "text",
  "text": { "body": "Olá! Aqui é a Maya da Pedido Feito." },
  "idempotency_key": "msg-unica-123"
}
```

### Template aprovado (para iniciar conversa fora da janela de 24h)
```json
{
  "messaging_product": "whatsapp",
  "to": "5551999999999",
  "type": "template",
  "template": {
    "name": "nome_do_template",
    "language": { "code": "pt_BR" },
    "components": [
      {
        "type": "body",
        "parameters": [{ "type": "text", "text": "Cliente" }]
      }
    ]
  }
}
```

### Tratamento de Erros do Meta-Proxy
- `401`: Token ausente ou inválido (`Authorization: Bearer <channel_token>`)
- `403`: Canal desconectado ou suspenso
- `429`: Limite de 100 req/min por canal (respeitar `Retry-After`)
- `503 CHANNEL_DISCONNECTED`: Token Meta revogado — reconectar via `connect_url` sem recriar o canal
- Erro Meta `131047`: Fora da janela de 24h — exigir disparo via `template`
- Erro Meta `141006`: Método de pagamento pendente na WABA para conversas iniciadas pela empresa (conversas iniciadas pelo cliente na janela de 24h continuam operando em modo `LIMITED`).

---

## 2. Recebimento de Webhooks (`POST /api/webhooks/coexy` e `/api/webhooks/omnichannel`)

### Headers entregues pelo Coexy
- `X-Coexy-Signature: sha256=<hex>` — HMAC-SHA256 sobre o raw body usando `COEXY_HMAC_SECRET`
- `webhook-id: <uuid>` — identificador único da entrega para idempotência
- `webhook-timestamp: <unix_seconds>`
- `User-Agent: Coexy-Webhooks/1.0`

### Regras de Segurança e Idempotência
1. Verificar `X-Coexy-Signature` em tempo constante (`hash_equals`) sobre `$request->getContent()` quando `COEXY_HMAC_SECRET` estiver configurado; rejeitar com `401` se inválido.
2. Descartar entregas repetidas pelo `webhook-id` e mensagens repetidas pelo `wamid` (`entry[].changes[].value.messages[].id`), respondendo `200 OK` rapidamente (`< 10s`).
3. Suportar eventos nativos da Meta (`entry[].changes[].value.messages[]`, `statuses[]`) e eventos próprios do Coexy (`channel_status_update`, `channel_health_update`).
