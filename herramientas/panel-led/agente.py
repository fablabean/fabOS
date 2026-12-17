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
import base64
import hashlib
import json
import logging
import os
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

PREFIJO = 'fabos-'
AGENTE = 'fabos-led-puente/1'
CLAVES_TEXTO = ('type', 'text', 'color', 'bg', 'duration', 'enabled')
CLAVES_IMAGEN = ('type', 'file', 'duration', 'enabled')
CLAVES_RELOJ = ('type', 'color', 'duration', 'enabled')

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
    if e['tipo'] == 'reloj':
        return {'id': e['id'], 'type': 'clock', 'color': e['color'], 'duration': e['duracion'], 'enabled': True}
    return {'id': e['id'], 'type': 'image', 'file': archivo, 'fit': 'contain', 'duration': e['duracion'], 'enabled': True}


def lo_nuestro_ya_esta(actual, deseados):
    """Si lo de fabOS en la lista del panel ya es lo deseado (mismos elementos, mismos valores)."""
    propios = {str(i.get('id')): i for i in actual if str(i.get('id', '')).startswith(PREFIJO)}
    if set(propios) != {d['id'] for d in deseados}:
        return False
    for d in deseados:
        claves = {'text': CLAVES_TEXTO, 'clock': CLAVES_RELOJ}.get(d['type'], CLAVES_IMAGEN)
        if any(propios[d['id']].get(k) != d.get(k) for k in claves):
            return False
    return True


def fusionar(actual, deseados):
    """Lo ajeno intacto y en su sitio; lo de fabOS cambia donde esta y lo nuevo va al final."""
    por_id, puestos, lista = {d['id']: d for d in deseados}, set(), []
    for i in actual:
        iden = str(i.get('id', ''))
        if not iden.startswith(PREFIJO):
            lista.append(i)
        elif iden in por_id:
            lista.append(por_id[iden])
            puestos.add(iden)
    return lista + [d for d in deseados if d['id'] not in puestos]


def reordenar(lista, ids):
    """La lista en el orden pedido; lo que no se nombra va detras, en su orden."""
    posicion = {str(i): n for n, i in enumerate(ids)}
    return sorted(lista, key=lambda i: posicion.get(str(i.get('id')), len(posicion)))


def miniatura(datos):
    """Una imagen chica para fabOS. Con Pillow se reduce; sin el, solo se manda si ya es pequena."""
    try:
        import io
        from PIL import Image
        with Image.open(io.BytesIO(datos)) as im:
            im.seek(0)
            im = im.convert('RGBA')
            im.thumbnail((128, 128))
            salida = io.BytesIO()
            im.save(salida, 'PNG')
            return salida.getvalue()
    except Exception:
        return datos if len(datos) <= 1_000_000 else None


class Puente:
    def __init__(self, conf):
        self.fabos = conf.get('fabos_url', 'https://fablabean.com').rstrip('/')
        self.clave = conf['clave']
        self.panel = conf.get('panel_url', 'http://127.0.0.1').rstrip('/')
        self.ruta_estado = conf.get('estado', '/var/lib/fabos-led/estado.json')
        self.guardado = self._leer()
        self.memoria = self.guardado.get('imagenes', {})  # archivo del panel -> {md5, nombre}
        self.reportado = None
        self.hechas = set()  # subidas que aun no se le han contado a fabOS

    # ---- lo guardado entre vueltas -------------------------------------------------
    def _leer(self):
        try:
            with open(self.ruta_estado, encoding='utf-8') as f:
                return json.load(f)
        except (OSError, ValueError):
            return {}

    def _guardar(self):
        try:
            os.makedirs(os.path.dirname(self.ruta_estado) or '.', exist_ok=True)
            with open(self.ruta_estado, 'w', encoding='utf-8') as f:
                self.guardado['imagenes'] = self.memoria
                json.dump(self.guardado, f)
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
        if e.get('medio'):  # ya esta en la biblioteca del panel: nada que subir
            nombre = self.guardado.get('renombres', {}).get(e['medio'], e['medio'])
            if nombre not in medios:
                raise Fallo('La imagen %s no esta en el panel' % e['medio'])
            return nombre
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

    def _ajustes(self, pedido, estado):
        """Brillo y paneles, y «reproducir ahora»: cada orden de fabOS se aplica una sola vez."""
        aj = pedido.get('ajustes')
        if aj and aj['huella'] != self.guardado.get('ajustes'):
            cuerpo = {}
            if 'brillo' in aj:
                cuerpo['brightness'] = aj['brillo']
            if 'brillos' in aj:
                cuerpo['panel_brightness'] = aj['brillos']
            if 'solo_panel' in aj:
                actual = estado['config'].get('layout') or {}
                cuerpo['layout'] = ({'mode': 'single', 'panel': aj['solo_panel'] - 1} if aj['solo_panel']
                                    else {'mode': 'full', 'panel': actual.get('panel', 0)})
            json_de(self.panel + '/api/settings', 'POST', json.dumps(cuerpo).encode(), {'Content-Type': 'application/json'})
            self.guardado['ajustes'] = aj['huella']
            log.info('Ajustes aplicados: %s', ', '.join(cuerpo))

        orden = pedido.get('reproducir')
        if orden and orden['n'] > self.guardado.get('reproducir', 0):
            ids = {i.get('id') for i in estado['config']['playlist']}
            if orden['id'] in ids:
                pedir(self.panel + '/api/play/' + urllib.parse.quote(orden['id']), 'POST')
                log.info('Mostrando ahora: %s', orden['id'])
                self.guardado['reproducir'] = orden['n']  # si aun no esta en la lista, espera a la vuelta siguiente

    def _subir(self, pedido, medios, errores):
        """Imagenes que se subieron en fabOS y van a la biblioteca del panel (sin agregarlas a la lista)."""
        for s in pedido.get('subir') or []:
            nombre = s['nombre']
            if nombre in medios or self.guardado.get('renombres', {}).get(nombre) in medios:
                self.hechas.add(nombre)
                continue
            try:
                datos = pedir(self.fabos + '/api/iot/led/subida?' + urllib.parse.urlencode({'nombre': nombre}),
                              cabeceras=self._cabecera(), espera=120)
                if hashlib.md5(datos).hexdigest() != s['md5']:
                    raise Fallo('El archivo %s llego incompleto' % nombre)
                cuerpo, cab = multipart(nombre, datos)
                guardados = json_de(self.panel + '/api/upload', 'POST', cuerpo, cab, espera=180).get('saved') or []
                if not guardados:
                    raise Fallo('El panel no acepto %s' % nombre)
                medios.add(guardados[0])
                self.guardado.setdefault('renombres', {})[nombre] = guardados[0]
                self.hechas.add(nombre)
                log.info('Subido a la biblioteca: %s', guardados[0])
            except (Fallo, OSError, ValueError) as ex:
                errores.append(str(ex))

    def _borrar(self, pedido, estado):
        """Archivos de la biblioteca que fabOS pidio borrar. Nunca uno que la lista este usando."""
        usados = {i.get('file') for i in estado['config']['playlist'] if i.get('type') == 'image'}
        medios = {m['name'] for m in estado.get('media', [])}
        for nombre in pedido.get('borrar') or []:
            if nombre in medios and nombre not in usados and not nombre.startswith(PREFIJO):
                pedir(self.panel + '/api/media/' + urllib.parse.quote(nombre), 'DELETE')
                log.info('Borrado de la biblioteca: %s', nombre)

    def contar_el_panel(self):
        """Le cuenta a fabOS que se ve en el panel: su lista, su biblioteca y una foto."""
        e = self.estado_del_panel()
        c = e['config']
        lista = []
        for i in c['playlist']:
            nombre = {'text': i.get('text'), 'image': i.get('file')}.get(i.get('type'), 'Reloj y fecha')
            lista.append({'id': str(i.get('id')), 'tipo': i.get('type', ''), 'nombre': nombre, 'duracion': i.get('duration'),
                          'activo': i.get('enabled', True)})
        actual = next((i for i in lista if i['id'] == str(e.get('current'))), None)
        informe = {'ahora': actual and actual['nombre'], 'actual': actual and actual['id'], 'lista': lista,
                   'medios': [m['name'] for m in e.get('media', [])], 'subidas_hechas': sorted(self.hechas),
                   'medios_info': [{'name': m['name'], 'mtime': m.get('mtime'), 'size': m.get('size')} for m in e.get('media', [])], 'brillo': c.get('brightness'),
                   'brillos': c.get('panel_brightness'), 'solo_panel': (c['layout']['panel'] + 1) if (c.get('layout') or {}).get('mode') == 'single' else 0}
        try:
            informe['vista'] = base64.b64encode(pedir(self.panel + '/api/preview.png')).decode()
        except OSError:
            pass  # sin foto este rato; el resto se cuenta igual
        r = json_de(self.fabos + '/api/iot/led/reporte', 'POST', json.dumps({k: v for k, v in informe.items() if v is not None}).encode(),
                    {**self._cabecera(), 'Content-Type': 'application/json'})
        self.hechas.clear()
        info = {m['name']: m for m in informe['medios_info']}
        for nombre in (r or {}).get('faltan', []):  # las miniaturas que fabOS aun no tiene
            if nombre not in info:
                continue
            try:
                chica = miniatura(pedir(self.panel + '/media/' + urllib.parse.quote(nombre), espera=60))
                if chica:
                    consulta = urllib.parse.urlencode({'nombre': nombre, 'mtime': info[nombre].get('mtime') or 0})
                    pedir(self.fabos + '/api/iot/led/medio?' + consulta, 'POST', chica,
                          {**self._cabecera(), 'Content-Type': 'application/octet-stream'}, espera=60)
            except OSError as ex:
                log.warning('Miniatura de %s: %s', nombre, ex)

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

            self._subir(pedido, medios, errores)
            deseados = []
            for e in pedido['elementos']:
                try:
                    deseados.append(a_elemento_del_panel(e, self._imagen(e, medios) if e['tipo'] == 'imagen' else None))
                except (Fallo, OSError, ValueError) as ex:
                    errores.append(str(ex))  # ese elemento no entra; los demas si

            nueva = fusionar(lista, deseados)
            orden = pedido.get('orden')
            if orden and orden['huella'] != self.guardado.get('orden'):
                nueva = reordenar(nueva, orden['ids'])
                self.guardado['orden'] = orden['huella']
            quitar = {str(i) for i in pedido.get('quitar') or [] if not str(i).startswith(PREFIJO)}
            nueva = [i for i in nueva if str(i.get('id')) not in quitar]  # lo que fabOS pidio quitar de la lista
            if not lo_nuestro_ya_esta(lista, deseados) or [i.get('id') for i in nueva] != [i.get('id') for i in lista]:
                json_de(self.panel + '/api/playlist', 'PUT', json.dumps(nueva).encode(),
                        {'Content-Type': 'application/json'})
                log.info('Panel actualizado: %d elemento(s) de fabOS', len(deseados))

            en_uso = {d['file'] for d in deseados if d['type'] == 'image'}
            for nombre in sorted(m for m in medios if m.startswith(PREFIJO) and m not in en_uso):
                pedir(self.panel + '/api/media/' + urllib.parse.quote(nombre), 'DELETE')
                self.memoria = {k: v for k, v in self.memoria.items() if v['nombre'] != nombre}
            self._ajustes(pedido, estado)
            self._borrar(pedido, estado)
            self._guardar()
        except (Fallo, OSError, ValueError, KeyError) as e:
            errores.append(str(e))
            log.error('%s', e)

        try:
            self.reportar(None if errores else huella, '; '.join(errores) or None)
            self.contar_el_panel()
        except (Fallo, OSError, ValueError, KeyError) as e:
            log.warning('No se pudo contar a fabOS: %s', e)


def una_foto(puente):
    """Manda una foto del panel a fabOS y dice cuantos segundos esperar para la siguiente."""
    try:
        foto = pedir(puente.panel + '/api/preview.png')
        r = json_de(puente.fabos + '/api/iot/led/vista', 'POST', foto,
                    {**puente._cabecera(), 'Content-Type': 'image/png'})
        return 3 if r.get('ver') else 20
    except (OSError, ValueError):
        return 20  # fabOS o el panel no responden: se reintenta luego


def vista_en_vivo(puente):
    """Fotos seguidas del panel, solo mientras alguien mira la vista en vivo en fabOS.

    Sin nadie mirando se pregunta cada 20 s si ya hay alguien; mirando, una foto cada 3 s.
    """
    while True:
        time.sleep(una_foto(puente))


def main():
    logging.basicConfig(level=logging.INFO, format='%(asctime)s %(message)s')
    ruta = sys.argv[1] if len(sys.argv) > 1 else '/etc/fabos-led.json'
    with open(ruta, encoding='utf-8') as f:
        conf = json.load(f)
    puente, pausa = Puente(conf), max(10, int(conf.get('intervalo', 30)))
    threading.Thread(target=vista_en_vivo, args=(puente,), daemon=True).start()
    while True:
        try:
            puente.ciclo()
        except Exception:  # un fallo raro no tumba el programa
            log.exception('Vuelta fallida')
        time.sleep(pausa)


if __name__ == '__main__':
    main()
