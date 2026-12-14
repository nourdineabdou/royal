import { useEffect, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { colors, radius } from '@/lib/theme';
import { Button } from './ui';

/** Fenêtre pour écrire un motif (problème signalé, refus…), au-dessus du clavier. */
export function NoteModal({ visible, title, placeholder, confirm, danger, onClose, onSubmit }: {
  visible: boolean; title: string; placeholder?: string; confirm: string; danger?: boolean;
  onClose: () => void; onSubmit: (note: string) => Promise<void> | void;
}) {
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (visible) setNote(''); }, [visible]);

  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <KeyboardAvoidingView style={st.back} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
        <Pressable style={StyleSheet.absoluteFill} onPress={onClose} />
        <View style={st.box}>
          <Text style={st.title}>{title}</Text>
          <TextInput
            autoFocus
            value={note}
            onChangeText={setNote}
            placeholder={placeholder}
            placeholderTextColor={colors.faint}
            multiline
            style={st.input}
          />
          <View style={{ flexDirection: 'row', gap: 10 }}>
            <Button title="Annuler" variant="secondary" onPress={onClose} style={{ flex: 1 }} />
            <Button
              title={confirm}
              variant={danger ? 'danger' : 'primary'}
              loading={busy}
              disabled={!note.trim()}
              style={{ flex: 1 }}
              onPress={async () => { setBusy(true); try { await onSubmit(note.trim()); } finally { setBusy(false); } }}
            />
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const st = StyleSheet.create({
  back: { flex: 1, backgroundColor: 'rgba(15,23,42,0.5)', justifyContent: 'flex-end' },
  box: { backgroundColor: '#fff', borderTopLeftRadius: radius.xl, borderTopRightRadius: radius.xl, padding: 18, gap: 14, paddingBottom: 28 },
  title: { fontSize: 18, fontWeight: '800', color: colors.text },
  input: { minHeight: 90, borderWidth: 1, borderColor: colors.border, borderRadius: radius.md, padding: 12, fontSize: 16, textAlignVertical: 'top', color: colors.text },
});
