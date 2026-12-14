// Graba el firmware en una pantalla nueva por USB y le deja wifi y clave, todo
// desde el navegador (Web Serial: Chrome o Edge, en https o en localhost).
// El protocolo serie es el del firmware (herramientas/pantalla-epaper).
// esptool-js 0.7.1 va vendorizado en ../esptool, como jsQR.
import { ESPLoader, Transport } from '../esptool/esptool.js';

const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

/** `red` vacía: solo graba el programa y deja la configuración que tuviera. */
export async function instalar({ manifiesto, base, red, claveWifi, pedirClave, decir }) {
    // Lo primero: el navegador solo deja elegir puerto justo tras el clic.
    const puerto = await navigator.serial.requestPort();

    await grabar(puerto, manifiesto, base, decir);

    if (red) {
        await configurar(puerto, red, claveWifi, pedirClave, decir);
    } else {
        decir('Listo: programa actualizado.');
    }
}

async function grabar(puerto, manifiesto, base, decir) {
    decir('Descargando el programa…');
    const partes = await Promise.all(manifiesto.partes.map(async (p) => {
        const r = await fetch(`${base}/${p.archivo}?v=${manifiesto.version}`, { cache: 'no-store' });
        if (!r.ok) throw new Error(`No se pudo descargar ${p.archivo}.`);

        return { data: new Uint8Array(await r.arrayBuffer()), address: p.direccion };
    }));

    const transporte = new Transport(puerto, false);

    try {
        const cargador = new ESPLoader({ transport: transporte, baudrate: 460800 });
        decir('Buscando la placa…');
        await cargador.main();

        if (cargador.chip.CHIP_NAME !== manifiesto.chip) {
            throw new Error(`Esa placa es ${cargador.chip.CHIP_NAME}, no ${manifiesto.chip}. No se grabó nada.`);
        }

        await cargador.writeFlash({
            fileArray: partes,
            flashMode: 'keep',
            flashFreq: 'keep',
            flashSize: 'keep',
            eraseAll: false,
            compress: true,
            reportProgress: (i, hecho, total) => decir(`Grabando parte ${i + 1} de ${partes.length}: ${Math.round((100 * hecho) / total)} %`),
        });
        await cargador.after('hard_reset');
    } finally {
        await transporte.disconnect();
    }
}

async function configurar(puerto, red, claveWifi, pedirClave, decir) {
    await puerto.open({ baudRate: 115200 });

    const lector = puerto.readable.getReader();
    const texto = new TextDecoder();
    let recibido = '';
    const leyendo = (async () => {
        for (;;) {
            const { value, done } = await lector.read();
            if (done) return;
            recibido += texto.decode(value, { stream: true });
        }
    })().catch(() => {});

    const enviar = async (cadena) => {
        const escritor = puerto.writable.getWriter();
        await escritor.write(new TextEncoder().encode(cadena));
        escritor.releaseLock();
    };

    // Envía (repitiendo cada `cada` ms, si se pide) hasta que la placa conteste.
    const pedir = async (cadena, respuesta, plazo, cada = 0) => {
        recibido = '';
        await enviar(cadena);
        const fin = Date.now() + plazo;
        let ultimo = Date.now();

        while (Date.now() < fin) {
            const hallado = recibido.match(respuesta);
            if (hallado) return hallado[0];
            if (cada && Date.now() - ultimo >= cada) {
                await enviar(cadena);
                ultimo = Date.now();
            }
            await esperar(50);
        }

        throw new Error('La placa no contestó. Desconecta el cable, vuelve a conectarlo e inténtalo otra vez.');
    };

    const reiniciar = async () => {
        await puerto.setSignals({ dataTerminalReady: false, requestToSend: true });
        await esperar(100);
        await puerto.setSignals({ requestToSend: false });
    };

    try {
        decir('Preparando la placa…');
        // Con clave guardada la pantalla se duerme enseguida y solo escucha
        // «TOKN» al arrancar: se le quita primero para poder configurarla.
        await reiniciar();
        await pedir('TOKN\n', /TOKEN BORRADO/, 15000, 200);
        await pedir('PING', /PONG/, 40000, 500);

        decir(`Conectando a la red «${red}»…`);
        const wifi = await pedir(`WIFI${red}\n${claveWifi}\n`, /(IP \d[\d.]+|ERR wifi[^\n]*)(?=\r?\n)/, 60000);
        if (!wifi.startsWith('IP')) {
            throw new Error('No se pudo conectar al wifi. Revisa el nombre y la clave, y que sea de 2,4 GHz.');
        }

        if (!pedirClave) {
            decir('Programa y wifi listos. La clave de fabOS no se escribió.');

            return;
        }

        decir('Escribiendo la clave de fabOS…');
        await pedir(`TOKN${await pedirClave()}\n`, /TOKEN OK/, 10000);
        await reiniciar();
        decir('Listo. La pantalla mostrará la agenda del salón en unos segundos.');
    } finally {
        await lector.cancel();
        await leyendo;
        lector.releaseLock();
        await puerto.close();
    }
}
