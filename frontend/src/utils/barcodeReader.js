/* Lecteur de codes-barres (F26), chargé à la demande : la bibliothèque et son WebAssembly ne pèsent que sur la page
   de scan. Le `.wasm` est servi par le site : par défaut, zxing-wasm irait le chercher sur jsDelivr. */
let loading = null

async function load() {
  const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] = await Promise.all([
    import('barcode-detector/ponyfill'),
    import('zxing-wasm/reader/zxing_reader.wasm?url'),
  ])
  await prepareZXingModule({
    overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) },
    fireImmediately: true,
  })
  return new BarcodeDetector({ formats: ['ean_13', 'ean_8', 'upc_a'] })
}

// Une seule initialisation : chaque appel à prepareZXingModule retéléchargerait le `.wasm`. Un échec se retente.
export function loadBarcodeReader() {
  loading ??= load().catch((error) => {
    loading = null
    throw error
  })
  return loading
}
