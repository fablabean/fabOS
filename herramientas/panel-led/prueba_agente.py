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
        self.ajustes = None
        self.reproducir = None
        self.orden = None
        self.borrar = []
        self.subir = []
        self.quitar = []
        self.mirando = False
        self.fotos = 0
        self.miniaturas = {}
        self.reportes = []
        self.config_extra = {'brightness': 100, 'panel_brightness': [100] * 4, 'layout': {'mode': 'full', 'panel': 0}}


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
                    return self.responder(200, {'config': {'playlist': mundo.playlist, **mundo.config_extra}, 'current': 'f17c0590',
                                                'media': [{'name': m} for m in mundo.media]})
                if ruta.path == '/api/settings' and metodo == 'POST':
                    cambios = json.loads(cuerpo)
                    mundo.config_extra.update(cambios)
                    return self.responder(200, {'ok': True})
                if ruta.path.startswith('/api/play/') and metodo == 'POST':
                    return self.responder(200, {'ok': True})
                if ruta.path.startswith('/media/'):
                    return self.responder(200, b'GIF8-chica')
                if ruta.path == '/api/preview.png':
                    return self.responder(200, b'\x89PNGfoto')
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
                    return self.responder(200, {'huella': huella, 'elementos': mundo.elementos,
                                                'ajustes': mundo.ajustes, 'reproducir': mundo.reproducir,
                                                'orden': mundo.orden, 'borrar': mundo.borrar, 'subir': mundo.subir, 'quitar': mundo.quitar})
                if ruta.path == '/api/iot/led/vista' and metodo == 'POST':
                    mundo.fotos += 1
                    return self.responder(200, {'ok': True, 'ver': mundo.mirando})
                if ruta.path == '/api/iot/led/reporte' and metodo == 'POST':
                    mundo.reportes.append(json.loads(cuerpo))
                    return self.responder(200, {'ok': True, 'faltan': [m for m in mundo.media if m not in mundo.miniaturas][:4]})
                if ruta.path == '/api/iot/led/medio' and metodo == 'POST':
                    mundo.miniaturas[urllib.parse.parse_qs(ruta.query)['nombre'][0]] = cuerpo
                    return self.responder(200, {'ok': True})
                if ruta.path == '/api/iot/led/subida':
                    return self.responder(200, IMAGEN)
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

    def test_ajustes_de_pantalla_se_aplican_una_vez_y_no_pisan_lo_hecho_a_mano(self):
        self.m.ajustes = {'huella': 'a1', 'brillo': 40, 'solo_panel': 2}
        self.p.ciclo()
        self.assertEqual(self.m.config_extra['brightness'], 40)
        self.assertEqual(self.m.config_extra['layout'], {'mode': 'single', 'panel': 1})  # el panel 2 es el indice 1

        self.m.config_extra['brightness'] = 75  # alguien lo cambia desde la IP del panel
        self.p.ciclo()
        self.assertEqual(self.m.config_extra['brightness'], 75)  # misma huella: no se pisa

        self.m.ajustes = {'huella': 'a2', 'brillos': [10, 20, 30, 40], 'solo_panel': 0}
        self.p.ciclo()
        self.assertEqual(self.m.config_extra['panel_brightness'], [10, 20, 30, 40])
        self.assertEqual(self.m.config_extra['layout']['mode'], 'full')

    def test_reproducir_ahora_una_vez_por_orden(self):
        self.m.reproducir = {'id': 'f17c0590', 'n': 1}
        self.p.ciclo()
        self.p.ciclo()
        self.assertEqual([c for c in self.m.llamadas if '/api/play/' in c[2]], [('panel', 'POST', '/api/play/f17c0590')])
        self.m.reproducir = {'id': 'f17c0590', 'n': 2}
        self.p.ciclo()
        self.assertEqual(len([c for c in self.m.llamadas if '/api/play/' in c[2]]), 2)

    def test_reloj_y_imagen_de_la_biblioteca(self):
        self.m.media.append('gaf10.gif')
        self.m.elementos = [{'id': 'fabos-3', 'tipo': 'reloj', 'duracion': 8, 'color': '#00d0ff'},
                            {'id': 'fabos-4', 'tipo': 'imagen', 'duracion': 7, 'medio': 'gaf10.gif'}]
        self.p.ciclo()
        self.assertEqual(self.m.playlist[2], {'id': 'fabos-3', 'type': 'clock', 'color': '#00d0ff', 'duration': 8, 'enabled': True})
        self.assertEqual(self.m.playlist[3]['file'], 'gaf10.gif')
        self.assertEqual([c for c in self.escrituras() if c[2] == '/api/upload'], [])  # nada que subir
        antes = len(self.escrituras())
        self.p.ciclo()
        self.assertEqual(len(self.escrituras()), antes)

    def test_le_cuenta_a_fabos_que_se_ve_en_el_panel(self):
        self.p.ciclo()
        r = self.m.reportes[-1]
        self.assertEqual(r['actual'], 'f17c0590')
        self.assertEqual(r['ahora'], 'logofablab27.png')
        self.assertEqual([i['id'] for i in r['lista']], ['f17c0590', '72a7752e'])
        self.assertEqual(r['medios'], ['logofablab27.png'])
        self.assertEqual(r['brillo'], 100)
        self.assertTrue(r['vista'])

    def test_orden_de_la_lista_se_aplica_una_vez_y_lo_nuevo_no_rompe_el_sitio(self):
        self.m.elementos = [TEXTO]
        self.p.ciclo()  # logo, bienvenida, fabos-1
        self.m.orden = {'huella': 'o1', 'ids': ['fabos-1', 'f17c0590', '72a7752e']}
        self.p.ciclo()
        self.assertEqual([i['id'] for i in self.m.playlist], ['fabos-1', 'f17c0590', '72a7752e'])
        antes = len(self.escrituras())
        self.p.ciclo()
        self.assertEqual(len(self.escrituras()), antes)  # misma orden: nada que escribir

        self.m.elementos = [dict(TEXTO, texto='Otro')]  # cambia un elemento de fabOS: se queda donde estaba
        self.p.ciclo()
        self.assertEqual([i['id'] for i in self.m.playlist], ['fabos-1', 'f17c0590', '72a7752e'])
        self.assertEqual(self.m.playlist[0]['text'], 'Otro')

    def test_las_miniaturas_de_la_biblioteca_suben_a_fabos(self):
        self.p.ciclo()
        self.assertEqual(self.m.miniaturas, {'logofablab27.png': b'GIF8-chica'})

    def test_borra_de_la_biblioteca_lo_pedido_pero_nunca_lo_que_la_lista_usa(self):
        self.m.media += ['sobra.gif']
        self.m.borrar = ['sobra.gif', 'logofablab27.png', 'no-existe.png']
        self.p.ciclo()
        self.assertEqual(self.m.media, ['logofablab27.png'])  # el logo esta en la lista: se queda

    def test_lo_subido_en_fabos_va_a_la_biblioteca_una_vez_y_se_cuenta(self):
        self.m.subir = [{'nombre': 'nuevo.gif', 'md5': hashlib.md5(IMAGEN).hexdigest()}]
        self.m.elementos = [{'id': 'fabos-9', 'tipo': 'imagen', 'duracion': 5, 'medio': 'nuevo.gif'}]  # se agrega ya a la lista
        self.p.ciclo()
        self.assertIn('nuevo.gif', self.m.media)
        self.assertEqual(self.m.playlist[-1]['file'], 'nuevo.gif')
        self.assertEqual(len([c for c in self.m.llamadas if c[2] == '/api/upload']), 1)
        self.p.ciclo()
        self.assertEqual(self.m.reportes[-1]['subidas_hechas'], ['nuevo.gif'])  # fabOS se entera en la vuelta siguiente
        self.p.ciclo()
        self.assertEqual(len([c for c in self.m.llamadas if c[2] == '/api/upload']), 1)  # y no se sube otra vez

    def test_quita_de_la_lista_lo_pedido_pero_no_toca_lo_demas_ni_lo_de_fabos(self):
        self.m.elementos = [TEXTO]
        self.p.ciclo()
        self.m.quitar = ['72a7752e', 'fabos-1']  # la bienvenida del panel se va; lo de fabOS se maneja desde fabOS
        self.p.ciclo()
        self.assertEqual([i['id'] for i in self.m.playlist], ['f17c0590', 'fabos-1'])
        self.assertIn('logofablab27.png', self.m.media)  # el archivo de la biblioteca no se borra

    def test_fotos_seguidas_solo_si_alguien_mira(self):
        self.assertEqual(agente.una_foto(self.p), 20)  # nadie mira: se pregunta de vez en cuando
        self.m.mirando = True
        self.assertEqual(agente.una_foto(self.p), 3)   # mirando: una cada 3 segundos
        self.assertEqual(self.m.fotos, 2)
        self.m.fabos_caido = True
        self.assertEqual(agente.una_foto(self.p), 20)  # sin fabOS no pasa nada


if __name__ == '__main__':
    unittest.main()
