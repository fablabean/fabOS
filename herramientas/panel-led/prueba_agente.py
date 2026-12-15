"""Prueba del puente contra un panel y un fabOS de mentira (no toca el panel real):

    python prueba_agente.py
"""
import hashlib
import json
import tempfile
import threading
import unittest
import urllib.parse
from http.server import BaseHTTPRequestHandler, HTTPServer

import agente

LOGO = {'id': 'f17c0590', 'type': 'image', 'file': 'logofablab27.png', 'duration': 10.0, 'enabled': True}
BIENVENIDA = {'id': '72a7752e', 'type': 'text', 'text': 'BIENVENIDOS', 'color': '#239f97', 'bg': '#000', 'duration': 15.0, 'enabled': True}
IMAGEN = b'PNG-DE-PRUEBA'


class Mundo:
    """Un panel y un fabOS falsos, con lo que les llega."""

    def __init__(self):
        self.playlist = [dict(LOGO), dict(BIENVENIDA)]
        self.media = ['logofablab27.png']
        self.elementos = []
        self.fabos_caido = False
        self.panel_caido = False
        self.llamadas = []   # (metodo, ruta)
        self.informes = []   # consultas de fabOS con huella o error


def servidor(mundo, es_panel):
    class H(BaseHTTPRequestHandler):
        def log_message(self, *a):
            pass

        def responder(self, codigo, cuerpo):
            datos = cuerpo if isinstance(cuerpo, bytes) else json.dumps(cuerpo).encode()
            self.send_response(codigo)
            self.send_header('Content-Length', str(len(datos)))
            self.end_headers()
            self.wfile.write(datos)

        def manejar(self, metodo):
            ruta = urllib.parse.urlparse(self.path)
            n = int(self.headers.get('Content-Length') or 0)
            cuerpo = self.rfile.read(n) if n else b''
            mundo.llamadas.append((('panel' if es_panel else 'fabos'), metodo, ruta.path + ('?' + ruta.query if ruta.query else '')))
            if (es_panel and mundo.panel_caido) or (not es_panel and mundo.fabos_caido):
                return self.responder(500, {})
            if es_panel:
                if ruta.path == '/api/state':
                    return self.responder(200, {'config': {'playlist': mundo.playlist}, 'media': [{'name': m} for m in mundo.media]})
                if ruta.path == '/api/playlist' and metodo == 'PUT':
                    mundo.playlist = json.loads(cuerpo)
                    return self.responder(200, {'ok': True})
                if ruta.path == '/api/upload' and metodo == 'POST':
                    nombre = cuerpo.split(b'filename="')[1].split(b'"')[0].decode()
                    mundo.media.append(nombre)
                    return self.responder(200, {'saved': [nombre]})
                if ruta.path.startswith('/api/media/') and metodo == 'DELETE':
                    mundo.media.remove(urllib.parse.unquote(ruta.path[len('/api/media/'):]))
                    return self.responder(200, {'ok': True})
            else:
                assert self.headers['Authorization'] == 'Bearer led_clave'
                if ruta.path == '/api/iot/led/estado':
                    q = urllib.parse.parse_qs(ruta.query)
                    if q:
                        mundo.informes.append({k: v[0] for k, v in q.items()})
                    huella = hashlib.md5(json.dumps(mundo.elementos).encode()).hexdigest()
                    return self.responder(200, {'huella': huella, 'elementos': mundo.elementos})
                if ruta.path.startswith('/api/iot/led/imagen/'):
                    return self.responder(200, IMAGEN)
            self.responder(404, {})

        def do_GET(self): self.manejar('GET')
        def do_PUT(self): self.manejar('PUT')
        def do_POST(self): self.manejar('POST')
        def do_DELETE(self): self.manejar('DELETE')

    s = HTTPServer(('127.0.0.1', 0), H)
    threading.Thread(target=s.serve_forever, daemon=True).start()
    return s


TEXTO = {'id': 'fabos-1', 'tipo': 'texto', 'duracion': 12, 'texto': 'Hola', 'color': '#ffcc00', 'fondo': '#000000'}
FOTO = {'id': 'fabos-2', 'tipo': 'imagen', 'duracion': 9, 'archivo': 'fabos-2.png', 'md5': hashlib.md5(IMAGEN).hexdigest(), 'bytes': 13}


class PruebaPuente(unittest.TestCase):
    def setUp(self):
        self.m = Mundo()
        self.fabos, self.panel = servidor(self.m, False), servidor(self.m, True)
        estado = tempfile.NamedTemporaryFile(suffix='.json', delete=False).name
        self.p = agente.Puente({'clave': 'led_clave', 'estado': estado,
                                'fabos_url': 'http://127.0.0.1:%d' % self.fabos.server_port,
                                'panel_url': 'http://127.0.0.1:%d' % self.panel.server_port})

    def tearDown(self):
        self.fabos.shutdown(), self.panel.shutdown()

    def escrituras(self):
        return [c for c in self.m.llamadas if c[0] == 'panel' and c[1] != 'GET']

    def test_lo_ajeno_no_se_toca_y_lo_de_fabos_se_pone_una_sola_vez(self):
        self.m.elementos = [TEXTO, FOTO]
        self.p.ciclo()

        self.assertEqual(self.m.playlist[:2], [LOGO, BIENVENIDA])  # el logo y la bienvenida, intactos y primeros
        self.assertEqual([i['id'] for i in self.m.playlist], ['f17c0590', '72a7752e', 'fabos-1', 'fabos-2'])
        self.assertEqual(self.m.playlist[3]['file'], 'fabos-2.png')
        self.assertIn('fabos-2.png', self.m.media)
        subidas = [c for c in self.escrituras() if c[2] == '/api/upload']
        self.assertEqual(len(subidas), 1)  # sin ?add=1: no agrega a la lista por su cuenta
        self.assertEqual(self.m.informes[-1]['huella'], hashlib.md5(json.dumps(self.m.elementos).encode()).hexdigest())

        # Segunda vuelta con lo mismo: ni PUT ni subida.
        antes = len(self.escrituras())
        self.p.ciclo()
        self.assertEqual(len(self.escrituras()), antes)

    def test_lo_que_fabos_quita_sale_de_la_lista_y_se_borra_su_imagen(self):
        self.m.elementos = [TEXTO, FOTO]
        self.p.ciclo()
        self.m.elementos = [TEXTO]
        self.p.ciclo()

        self.assertEqual([i['id'] for i in self.m.playlist], ['f17c0590', '72a7752e', 'fabos-1'])
        self.assertNotIn('fabos-2.png', self.m.media)
        self.assertIn('logofablab27.png', self.m.media)  # lo ajeno no se borra jamas

    def test_si_fabos_no_responde_el_panel_se_queda_como_esta(self):
        self.m.elementos = [TEXTO]
        self.p.ciclo()
        puesto = json.dumps(self.m.playlist)
        self.m.fabos_caido = True
        self.m.elementos = []
        self.p.ciclo()
        self.assertEqual(json.dumps(self.m.playlist), puesto)

    def test_si_el_panel_no_responde_se_le_cuenta_a_fabos(self):
        self.m.elementos = [TEXTO]
        self.m.panel_caido = True
        self.p.ciclo()
        self.assertIn('error', self.m.informes[-1])
        self.assertNotIn('huella', self.m.informes[-1])

    def test_una_imagen_incompleta_no_entra_pero_el_resto_si(self):
        self.m.elementos = [TEXTO, dict(FOTO, md5='0' * 32)]
        self.p.ciclo()
        self.assertEqual([i['id'] for i in self.m.playlist], ['f17c0590', '72a7752e', 'fabos-1'])
        self.assertIn('incompleta', self.m.informes[-1]['error'])


if __name__ == '__main__':
    unittest.main()
