"""Build an inactive, credential-free n8n workflow for later import."""
import json
from pathlib import Path
root = Path(__file__).resolve().parents[1]
workflow = {
    'name': 'Komorebi Libros · Asistente de catálogo',
    'active': False,
    'nodes': [
        {'id': 'komorebi-webhook', 'name': 'Recibir consulta', 'type': 'n8n-nodes-base.webhook', 'typeVersion': 2,
         'position': [260, 300], 'webhookId': 'komorebi-catalogo',
         'parameters': {'httpMethod': 'POST', 'path': 'komorebi-catalogo', 'authentication': 'headerAuth', 'responseMode': 'responseNode', 'options': {}}},
        {'id': 'komorebi-search', 'name': 'Consultar catálogo', 'type': 'n8n-nodes-base.code', 'typeVersion': 2,
         'position': [500, 300], 'parameters': {'jsCode': (root / 'integrations/n8n/catalog-search.js').read_text(encoding='utf-8')}},
        {'id': 'komorebi-response', 'name': 'Responder a Drupal', 'type': 'n8n-nodes-base.respondToWebhook', 'typeVersion': 1.4,
         'position': [740, 300], 'parameters': {'respondWith': 'json', 'responseBody': '={{ $json }}', 'options': {'responseCode': 200}}},
    ],
    'connections': {
        'Recibir consulta': {'main': [[{'node': 'Consultar catálogo', 'type': 'main', 'index': 0}]]},
        'Consultar catálogo': {'main': [[{'node': 'Responder a Drupal', 'type': 'main', 'index': 0}]]},
    },
    'settings': {'executionOrder': 'v1', 'saveDataSuccessExecution': 'none', 'saveDataErrorExecution': 'none'},
    'pinData': {},
}
path = root / 'integrations/n8n/komorebi-catalogo.json'
path.write_text(json.dumps(workflow, ensure_ascii=False, indent=2), encoding='utf-8')
print(path)
