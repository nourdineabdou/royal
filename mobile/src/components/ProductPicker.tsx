import Ionicons from '@expo/vector-icons/Ionicons';
import { useEffect, useMemo, useState } from 'react';
import { FlatList, KeyboardAvoidingView, Modal, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useSession } from '@/lib/session';
import { colors, radius } from '@/lib/theme';
import type { CatalogProduct } from '@/lib/types';
import { Loading } from './ui';

const clean = (t: string) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

/** Recherche d'un produit par nom, marque, référence ou code-barres. */
export function ProductPicker({ visible, onClose, onPick, extra }: {
  visible: boolean;
  onClose: () => void;
  onPick: (p: CatalogProduct) => void;
  extra?: (p: CatalogProduct) => string | null; // ex : quantité en stock
}) {
  const { catalog, loadCatalog } = useSession();
  const [q, setQ] = useState('');
  useEffect(() => { if (visible) { setQ(''); loadCatalog().catch(() => {}); } }, [visible, loadCatalog]);

  const list = useMemo(() => {
    if (!catalog) return [];
    const words = clean(q).split(/\s+/).filter(Boolean);
    if (!words.length) return catalog;
    return catalog.filter(p => {
      const hay = clean([p.name, p.brand, p.ref, ...p.packagings.map(x => `${x.brand ?? ''} ${x.barcode ?? ''}`)].join(' '));
      return words.every(w => hay.includes(w));
    });
  }, [catalog, q]);

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
      <SafeAreaView style={{ flex: 1, backgroundColor: colors.bg }} edges={['top', 'bottom']}>
        <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
          <View style={st.head}>
            <Pressable onPress={onClose} hitSlop={10} style={st.back}><Ionicons name="arrow-back" size={24} color={colors.text} /></Pressable>
            <View style={st.search}>
              <Ionicons name="search" size={20} color={colors.muted} />
              <TextInput
                autoFocus
                value={q}
                onChangeText={setQ}
                placeholder="Nom, marque, référence ou code…"
                placeholderTextColor={colors.faint}
                style={st.input}
                returnKeyType="search"
              />
              {q ? <Pressable onPress={() => setQ('')} hitSlop={8}><Ionicons name="close-circle" size={20} color={colors.faint} /></Pressable> : null}
            </View>
          </View>
          {!catalog ? <Loading text="Chargement des produits…" /> : (
            <FlatList
              data={list}
              keyExtractor={p => String(p.id)}
              keyboardShouldPersistTaps="handled"
              contentContainerStyle={{ padding: 12, gap: 8 }}
              initialNumToRender={20}
              ListEmptyComponent={<Text style={st.empty}>Aucun produit trouvé.</Text>}
              renderItem={({ item }) => {
                const more = extra?.(item);
                return (
                  <Pressable onPress={() => onPick(item)} style={({ pressed }) => [st.row, pressed && { backgroundColor: colors.primarySoft }]}>
                    <View style={st.icon}><Ionicons name="cube-outline" size={22} color={colors.primary} /></View>
                    <View style={{ flex: 1 }}>
                      <Text style={st.name} numberOfLines={2}>{item.name}</Text>
                      <Text style={st.sub} numberOfLines={1}>{item.summary || `Unité : ${item.unit_name || item.unit}`}</Text>
                      {more ? <Text style={st.more}>{more}</Text> : null}
                    </View>
                    <Ionicons name="chevron-forward" size={20} color={colors.faint} />
                  </Pressable>
                );
              }}
            />
          )}
        </KeyboardAvoidingView>
      </SafeAreaView>
    </Modal>
  );
}

const st = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, backgroundColor: '#fff', borderBottomWidth: 1, borderColor: colors.border },
  back: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  search: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: colors.bg, borderRadius: radius.md, paddingHorizontal: 12 },
  input: { flex: 1, height: 46, fontSize: 16, color: colors.text },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderRadius: radius.md, padding: 12, borderWidth: 1, borderColor: colors.border },
  icon: { width: 42, height: 42, borderRadius: 10, backgroundColor: colors.primarySoft, alignItems: 'center', justifyContent: 'center' },
  name: { fontSize: 16, fontWeight: '700', color: colors.text },
  sub: { fontSize: 13, color: colors.muted, marginTop: 2 },
  more: { fontSize: 13, color: colors.success, fontWeight: '700', marginTop: 2 },
  empty: { textAlign: 'center', color: colors.muted, marginTop: 40, fontSize: 15 },
});
