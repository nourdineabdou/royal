import Ionicons from '@expo/vector-icons/Ionicons';
import { CameraView, useCameraPermissions, type BarcodeType } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import { useRef, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors, radius } from '@/lib/theme';
import { Button } from './ui';

const TYPES: BarcodeType[] = ['ean13', 'ean8', 'upc_a', 'upc_e', 'code128', 'code39', 'code93', 'itf14', 'qr'];

export type ScanResult = { ok: boolean; text: string };

/**
 * Scanner plein écran, en continu : chaque code lu est traité (bip + vibration) et le scanner
 * reste ouvert pour le suivant. Lampe pour les magasins sombres, et saisie à la main si le code est abîmé.
 */
export function Scanner({ visible, onClose, onCode, title = 'Scanner un produit' }: {
  visible: boolean;
  onClose: () => void;
  onCode: (code: string) => Promise<ScanResult> | ScanResult;
  title?: string;
}) {
  const [permission, requestPermission] = useCameraPermissions();
  const [torch, setTorch] = useState(false);
  const [result, setResult] = useState<ScanResult | null>(null);
  const [manual, setManual] = useState('');
  const busy = useRef(false);
  const last = useRef({ code: '', at: 0 });

  const handle = async (raw: string) => {
    const code = raw.trim();
    const now = Date.now();
    // Même code lu plusieurs fois par seconde par la caméra : on attend 1,5 s avant de le recompter
    if (!code || busy.current || (code === last.current.code && now - last.current.at < 1500)) return;
    busy.current = true;
    last.current = { code, at: now };
    try {
      const r = await onCode(code);
      setResult(r);
      Haptics.notificationAsync(r.ok ? Haptics.NotificationFeedbackType.Success : Haptics.NotificationFeedbackType.Error);
    } catch (e: any) {
      setResult({ ok: false, text: e?.message || 'Erreur' });
    } finally {
      busy.current = false;
    }
  };

  const close = () => { setTorch(false); setResult(null); setManual(''); onClose(); };

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={close} statusBarTranslucent>
      <View style={st.root}>
        {visible && permission?.granted ? (
          <CameraView
            style={StyleSheet.absoluteFill}
            facing="back"
            enableTorch={torch}
            barcodeScannerSettings={{ barcodeTypes: TYPES }}
            onBarcodeScanned={e => handle(e.data)}
          />
        ) : null}

        <SafeAreaView style={st.overlay} edges={['top', 'bottom']}>
          <View style={st.top}>
            <Pressable onPress={close} style={st.round} hitSlop={8}><Ionicons name="close" size={26} color="#fff" /></Pressable>
            <Text style={st.title}>{title}</Text>
            <Pressable onPress={() => setTorch(t => !t)} style={[st.round, torch && { backgroundColor: '#FACC15' }]} hitSlop={8}>
              <Ionicons name={torch ? 'flash' : 'flash-outline'} size={22} color={torch ? '#000' : '#fff'} />
            </Pressable>
          </View>

          {!permission ? null : !permission.granted ? (
            <View style={st.perm}>
              <Ionicons name="camera-outline" size={56} color="#fff" />
              <Text style={st.permText}>Autorisez la caméra pour scanner les codes-barres.</Text>
              <Button title="Autoriser la caméra" icon="camera" onPress={requestPermission} />
            </View>
          ) : (
            <View style={st.frameWrap} pointerEvents="none">
              <View style={st.frame} />
              <Text style={st.help}>Placez le code-barres dans le cadre</Text>
            </View>
          )}

          <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
            {result && (
              <View style={[st.result, { backgroundColor: result.ok ? colors.success : colors.danger }]}>
                <Ionicons name={result.ok ? 'checkmark-circle' : 'alert-circle'} size={24} color="#fff" />
                <Text style={st.resultText}>{result.text}</Text>
              </View>
            )}
            <View style={st.bottom}>
              <View style={st.manual}>
                <TextInput
                  value={manual}
                  onChangeText={setManual}
                  placeholder="Ou tapez le code…"
                  placeholderTextColor="#94A3B8"
                  keyboardType="number-pad"
                  returnKeyType="done"
                  onSubmitEditing={() => { handle(manual); setManual(''); }}
                  style={st.manualInput}
                />
                <Pressable onPress={() => { handle(manual); setManual(''); }} style={st.ok}><Text style={st.okText}>OK</Text></Pressable>
              </View>
              <Button title="Terminer" icon="checkmark" variant="success" big onPress={close} />
            </View>
          </KeyboardAvoidingView>
        </SafeAreaView>
      </View>
    </Modal>
  );
}

const st = StyleSheet.create({
  root: { flex: 1, backgroundColor: '#000' },
  overlay: { flex: 1, justifyContent: 'space-between' },
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 16, paddingTop: 8 },
  round: { width: 46, height: 46, borderRadius: 23, backgroundColor: 'rgba(0,0,0,0.5)', alignItems: 'center', justifyContent: 'center' },
  title: { color: '#fff', fontSize: 17, fontWeight: '700' },
  frameWrap: { alignItems: 'center', gap: 12 },
  frame: { width: '78%', maxWidth: 360, aspectRatio: 1.6, borderWidth: 3, borderColor: '#fff', borderRadius: radius.lg },
  help: { color: '#fff', fontSize: 15, fontWeight: '600', textShadowColor: '#000', textShadowRadius: 4 },
  perm: { alignItems: 'center', gap: 16, padding: 32 },
  permText: { color: '#fff', fontSize: 16, textAlign: 'center' },
  result: { flexDirection: 'row', alignItems: 'center', gap: 10, marginHorizontal: 16, marginBottom: 10, padding: 14, borderRadius: radius.md },
  resultText: { flex: 1, color: '#fff', fontSize: 16, fontWeight: '700' },
  bottom: { padding: 16, gap: 10, backgroundColor: 'rgba(0,0,0,0.55)' },
  manual: { flexDirection: 'row', gap: 8 },
  manualInput: { flex: 1, height: 48, borderRadius: radius.md, backgroundColor: '#fff', paddingHorizontal: 14, fontSize: 17 },
  ok: { width: 64, height: 48, borderRadius: radius.md, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' },
  okText: { color: '#fff', fontWeight: '800', fontSize: 16 },
});
