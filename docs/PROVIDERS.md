# Contrats adaptateurs (à implémenter chez le fournisseur choisi)
Les adaptateurs n'envoient pas de vrais SMS ou paiements en environnement démo. Aucun fournisseur n'a été imposé.

## Messagerie
FLOW_DELIVERY_URL : HTTPS ; FLOW_DELIVERY_TOKEN : secret Bearer. POST JSON avec header Idempotency-Key = identifiant d'invitation : {channel:"SMS"|"WHATSAPP",recipient:"+...",text:"...",reference:"UUID"}. Réponse 2xx {provider_ref:"..."}. L'adaptateur gère les modèles WhatsApp requis et le consentement de contact. Pour email, transporter SMTP via MAIL_*.

## Paiement
FLOW_PAYMENT_URL / FLOW_PAYMENT_TOKEN. POST JSON {reference:"UUID",amount:2200,currency:"XAF"}, Idempotency-Key = référence d'intention ; réponse 2xx {provider_ref:"...",checkout_url:"https://..."}.
Les montants sont en unités mineures ISO (XAF = 0 décimale). Aucun succès payé n'est déduit du retour client. La confirmation est un webhook.
POST /api/v1/webhooks/payment : {event_id,reference,provider_ref,status:"PAID"|"FAILED",amount,currency}.
POST /api/v1/webhooks/delivery : {event_id,reference,provider_ref,status:"DELIVERED"|"FAILED"}.
Headers X-Flow-Timestamp (epoch secondes), X-Flow-Signature (HMAC-SHA256 hex du timestamp + "." + body HTTP brut), secret FLOW_WEBHOOK_SECRET min 32 caractères, tolérance 300 s ; jamais partagé au frontend.
