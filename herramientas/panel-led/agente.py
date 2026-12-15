#!/usr/bin/env python3
"""
Puente entre fabOS y un panel de LEDs (docs/PANEL-LED.md).

El panel vive en la red local y fabOS esta en internet: aqui, en la Raspberry
del panel, se pregunta a fabOS que debe mostrarse y se aplica al panel. Solo
salen conexiones; no se abre nada.

Regla de oro: solo se toca lo que es de fabOS. Sus elementos de la lista y sus
imagenes empiezan por «fabos-»; todo lo demas (el logo, un texto puesto a mano)
se deja exactamente como esta. Si fabOS no responde, el panel sigue como esta.

Solo libreria estandar: no hay nada que instalar con pip.
"""
import hashlib
import json
import logging
import os
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

PREFIJO = 'fabos-'
AGENTE = 'fabos-led-puente/1'
CLAVES_TEXTO = ('type', 'text', 'color', 'bg', 'duration', 'enabled')
CLAVES_IMAGEN = ('type', 'file', 'duration', 'enabled')

log = logging.getLogger('fabos-led')


class Fallo(Exception):
    """Algo no salio: el mensaje se le cuenta a fabOS."""


def pedir(url, metodo='GET', cuerpo=None, cabeceras=None, espera=15):
    peticion = urllib.request.Request(url, data=cuerpo, method=metodo, headers={'User-Agent': AGENTE, **(cabeceras or {})})
    with urllib.request.urlopen(peticion, timeout=espera) as r:
        return r.read()


def json_de(url, *a, **kw):
    return json.loads(pedir(url, *a, **kw) or b'null')


def multipart(nombre, contenido):
    limite = uuid.uuid4().hex
    cuerpo = (f'--{limite}\r\nContent-Disposition: form-data; name="files"; filename="{nombre}"\r\n'
              'Content-Type: application/octet-stream\r\n\r\n').encode() + contenido + f'\r\n--{limite}--\r\n'.encode()
    return cuerpo, {'Content-Type': f'multipart/form-data; boundary={limite}'}


def a_elemento_del_panel(e, archivo=None):
    """Como lo entiende el panel: lo que fabOS manda, en su formato."""
    if e['tipo'] == 'texto':
        return {'id': e['id'], 'type': 'text', 'text': e['texto'], 'color': e['color'], 'bg': e['fondo'],
                'size': 24, 'speed': 40, 'duration': e['duracion'], 'enabled': True}
    return {'id': e['id'], 'type': 'image', 'file': archivo, 'fit': 'contain', 'duration': e['duracion'], 'enabled': True}


def lo_nuestro_ya_esta(actual, deseados):
    """Si lo de fabOS en la lista del panel ya es lo deseado (mismo orden, mismos valores)."""
    propios = [i for i in actual if str(i.get('id', '')).startswith(PREFIJO)]
    if len(propios) != len(deseados):
        return False
    for p, d in zip(propios, deseados):
        claves = CLAVES_TEXTO if d['type'] == 'text' else CLAVES_IMAGEN
        if any(p.get(k) != d.get(k) for k in claves) or p.get('id') != d['id']:
            return False
    return True


def fusionar(actual, deseados):
    """Lo ajeno intacto y en su sitio; lo de fabOS, al final y como toca."""
    return [i for i in actual if not str(i.get('id', '')).startswith(PREFIJO)] + deseados


class Puente:
    def __init__(self, conf):
        self.fabos = conf.get('fabos_url', 'https://fablabean.com').rstrip('/')
        self.clave = conf['clave']
        self.panel = conf.get('panel_url', 'http://127.0.0.1').rstrip('/')
        self.ruta_estado = conf.get('estado', '/var/lib/fabos-led/estado.json')
        self.memoria = self._leer()  # archivo del panel -> {md5, nombre}
        self.reportado = None

    # ---- lo guardado entre vueltas -------------------------------------------------
    def _leer(self):
        try:
            with open(self.ruta_estado, encoding='utf-8') as f:
                return json.load(f).get('imagenes', {})
        except (OSError, ValueError):
            return {}

    def _guardar(self):
        try:
            os.makedirs(os.path.dirname(self.ruta_estado) or '.', exist_ok=True)
            with open(self.ruta_estado, 'w', encoding='utf-8') as f:
                json.dump({'imagenes': self.memoria}, f)
        except OSError as e:
            log.warning('No se pudo guardar el estado: %s', e)

    # ---- fabOS ---------------------------------------------------------------------
    def _cabecera(self):
        return {'Authorization': 'Bearer ' + self.clave, 'Accept': 'application/json'}

    def preguntar(self, huella=None, error=None):
        consulta = {k: v for k, v in (('huella', huella), ('error', (error or '')[:300] or None)) if v}
        url = self.fabos + '/api/iot/led/estado' + ('?' + urllib.parse.urlencode(consulta) if consulta else '')
        return json_de(url, cabeceras=self._cabecera())

    def reportar(self, huella, error):
        if (huella, error) != self.reportado:
            self.preguntar(huella, error)
            self.reportado = (huella, error)

    # ---- el panel ------------------------------------------------------------------
    def estado_del_panel(self):
        try:
            return json_de(self.panel + '/api/state')
        except (OSError, ValueError) as e:
            raise Fallo('El panel no responde: %s' % e)

    def _imagen(self, e, medios):
        """Deja la imagen en el panel (si no esta o cambio) y dice con que nombre quedo."""
        archivo, md5 = e['archivo'], e['md5']
        guardada = self.memoria.get(archivo)
        if guardada and guardada['md5'] == md5 and guardada['nombre'] in medios:
            return guardada['nombre']
        elemento = e['id'][len(PREFIJO):]
        datos = pedir(f'{self.fabos}/api/iot/led/imagen/{elemento}', cabeceras=self._cabecera(), espera=60)
        if hashlib.md5(datos).hexdigest() != md5:
            raise Fallo('La imagen %s llego incompleta' % archivo)
        cuerpo, cab = multipart(archivo, datos)  # sin ?add=1: la lista la arma este programa
        respuesta = json_de(self.panel + '/api/upload', 'POST', cuerpo, cab, espera=120)
        guardados = respuesta.get('saved') or []
        if not guardados:
            raise Fallo('El panel no acepto la imagen %s' % archivo)
        self.memoria[archivo] = {'md5': md5, 'nombre': guardados[0]}
        return guardados[0]

    def ciclo(self):
        """Una vuelta: preguntar, poner lo que falte, contar. Nunca deja el panel a medias."""
        try:
            pedido = self.preguntar()
        except (OSError, ValueError) as e:
            log.warning('fabOS no responde (%s): el panel se queda como esta', e)
            return
        huella, errores = pedido['huella'], []

        try:
            estado = self.estado_del_panel()
            lista = estado['config']['playlist']
            medios = {m['name'] for m in estado.get('media', [])}

            deseados = []
            for e in pedido['elementos']:
                try:
                    deseados.append(a_elemento_del_panel(e, self._imagen(e, medios) if e['tipo'] == 'imagen' else None))
                except (Fallo, OSError, ValueError) as ex:
                    errores.append(str(ex))  # ese elemento no entra; los demas si

            if not lo_nuestro_ya_esta(lista, deseados):
                json_de(self.panel + '/api/playlist', 'PUT', json.dumps(fusionar(lista, deseados)).encode(),
                        {'Content-Type': 'application/json'})
                log.info('Panel actualizado: %d elemento(s) de fabOS', len(deseados))

            en_uso = {d['file'] for d in deseados if d['type'] == 'image'}
            for nombre in sorted(m for m in medios if m.startswith(PREFIJO) and m not in en_uso):
                pedir(self.panel + '/api/media/' + urllib.parse.quote(nombre), 'DELETE')
                self.memoria = {k: v for k, v in self.memoria.items() if v['nombre'] != nombre}
            self._guardar()
        except (Fallo, OSError, ValueError, KeyError) as e:
            errores.append(str(e))
            log.error('%s', e)

        try:
            self.reportar(None if errores else huella, '; '.join(errores) or None)
        except (OSError, ValueError) as e:
            log.warning('No se pudo contar a fabOS: %s', e)


def main():
    logging.basicConfig(level=logging.INFO, format='%(asctime)s %(message)s')
    ruta = sys.argv[1] if len(sys.argv) > 1 else '/etc/fabos-led.json'
    with open(ruta, encoding='utf-8') as f:
        conf = json.load(f)
    puente, pausa = Puente(conf), max(10, int(conf.get('intervalo', 30)))
    while True:
        try:
            puente.ciclo()
        except Exception:  # un fallo raro no tumba el programa
            log.exception('Vuelta fallida')
        time.sleep(pausa)


if __name__ == '__main__':
    main()
