import Ionicons from '@expo/vector-icons/Ionicons';
import { forwardRef, type ReactNode } from 'react';
import {
  ActivityIndicator, Pressable, StyleSheet, Text, TextInput, View,
  type StyleProp, type TextInputInstance, type TextInputProps, type TextStyle, type ViewStyle,
} from 'react-native';
import { colors, radius } from '@/lib/theme';
import { useEnsureVisible } from './FormScroll';

export type IconName = keyof typeof Ionicons.glyphMap;

export function Card({ children, style, onPress }: { children: ReactNode; style?: StyleProp<ViewStyle>; onPress?: () => void }) {
  if (onPress) {
    return (
      <Pressable onPress={onPress} style={({ pressed }) => [s.card, style, pressed && { opacity: 0.75 }]}>
        {children}
      </Pressable>
    );
  }
  return <View style={[s.card, style]}>{children}</View>;
}

type BtnProps = {
  title: string;
  onPress?: () => void;
  icon?: IconName;
  variant?: 'primary' | 'secondary' | 'danger' | 'success' | 'ghost';
  loading?: boolean;
  disabled?: boolean;
  style?: StyleProp<ViewStyle>;
  big?: boolean;
};

export function Button({ title, onPress, icon, variant = 'primary', loading, disabled, style, big }: BtnProps) {
  const bg = { primary: colors.primary, secondary: '#fff', danger: colors.danger, success: colors.success, ghost: 'transparent' }[variant];
  const fg = variant === 'secondary' || variant === 'ghost' ? colors.primary : '#fff';
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      style={({ pressed }) => [
        s.btn, big && s.btnBig, { backgroundColor: bg },
        variant === 'secondary' && { borderWidth: 1, borderColor: colors.border },
        (disabled || loading) && { opacity: 0.5 }, pressed && { opacity: 0.8 }, style,
      ]}
    >
      {loading ? <ActivityIndicator color={fg} /> : (
        <>
          {icon && <Ionicons name={icon} size={big ? 22 : 18} color={fg} />}
          <Text style={[s.btnText, big && { fontSize: 17 }, { color: fg }]}>{title}</Text>
        </>
      )}
    </Pressable>
  );
}

type FieldProps = TextInputProps & { label?: string; hint?: string; error?: string | null; suffix?: string; inputStyle?: StyleProp<TextStyle> };

/** Champ de saisie : à l'activation, la page défile pour qu'il reste au-dessus du clavier. */
export const Field = forwardRef<TextInputInstance, FieldProps>(function Field({ label, hint, error, suffix, style, inputStyle, onFocus, ...props }, ref) {
  const ensure = useEnsureVisible();
  return (
    <View style={style}>
      {label && <Text style={s.label}>{label}</Text>}
      <View style={[s.inputWrap, !!error && { borderColor: colors.danger }]}>
        <TextInput
          ref={ref}
          placeholderTextColor={colors.faint}
          {...props}
          onFocus={e => { ensure(); onFocus?.(e); }}
          style={[s.input, inputStyle]}
        />
        {suffix ? <Text style={s.suffix}>{suffix}</Text> : null}
      </View>
      {error ? <Text style={s.error}>{error}</Text> : hint ? <Text style={s.hint}>{hint}</Text> : null}
    </View>
  );
});

export function Badge({ text, color = colors.primary, bg = colors.primarySoft }: { text: string; color?: string; bg?: string }) {
  return <View style={[s.badge, { backgroundColor: bg }]}><Text style={[s.badgeText, { color }]}>{text}</Text></View>;
}

export function Loading({ text = 'Chargement…' }: { text?: string }) {
  return (
    <View style={s.center}>
      <ActivityIndicator size="large" color={colors.primary} />
      <Text style={[s.hint, { marginTop: 8 }]}>{text}</Text>
    </View>
  );
}

export function Empty({ icon = 'file-tray-outline', title, text, action }: { icon?: IconName; title: string; text?: string; action?: ReactNode }) {
  return (
    <View style={[s.center, { paddingVertical: 40 }]}>
      <Ionicons name={icon} size={48} color={colors.faint} />
      <Text style={s.emptyTitle}>{title}</Text>
      {text ? <Text style={[s.hint, { textAlign: 'center' }]}>{text}</Text> : null}
      {action}
    </View>
  );
}

export function Notice({ kind = 'info', text, onClose }: { kind?: 'info' | 'success' | 'error' | 'warning'; text: string; onClose?: () => void }) {
  const map = {
    info: [colors.primarySoft, colors.primaryDark, 'information-circle'],
    success: [colors.successSoft, colors.success, 'checkmark-circle'],
    error: [colors.dangerSoft, colors.danger, 'alert-circle'],
    warning: [colors.warningSoft, colors.warning, 'warning'],
  } as const;
  const [bg, fg, icon] = map[kind];
  return (
    <View style={[s.notice, { backgroundColor: bg }]}>
      <Ionicons name={icon} size={20} color={fg} />
      <Text style={[s.noticeText, { color: fg }]}>{text}</Text>
      {onClose && <Pressable hitSlop={10} onPress={onClose}><Ionicons name="close" size={18} color={fg} /></Pressable>}
    </View>
  );
}

/** Nombre avec − et + (gros boutons faciles à toucher) et saisie directe. */
export function Stepper({ value, onChange, step = 1, suffix, width = 150 }: { value: string; onChange: (v: string) => void; step?: number; suffix?: string; width?: number }) {
  const ensure = useEnsureVisible();
  const n = parseFloat((value || '0').replace(',', '.')) || 0;
  const set = (v: number) => onChange(v <= 0 ? '' : String(Math.round(v * 1000) / 1000).replace('.', ','));
  return (
    <View style={[s.stepper, { width }]}>
      <Pressable hitSlop={6} onPress={() => set(n - step)} style={s.stepBtn}><Ionicons name="remove" size={20} color={colors.primary} /></Pressable>
      <TextInput
        value={value}
        onChangeText={t => onChange(t.replace(/[^0-9.,]/g, ''))}
        onFocus={ensure}
        keyboardType="decimal-pad"
        placeholder="0"
        placeholderTextColor={colors.faint}
        selectTextOnFocus
        style={s.stepInput}
      />
      {suffix ? <Text style={s.stepSuffix} numberOfLines={1}>{suffix}</Text> : null}
      <Pressable hitSlop={6} onPress={() => set(n + step)} style={s.stepBtn}><Ionicons name="add" size={20} color={colors.primary} /></Pressable>
    </View>
  );
}

export function SectionTitle({ children, right }: { children: ReactNode; right?: ReactNode }) {
  return (
    <View style={s.sectionRow}>
      <Text style={s.section}>{children}</Text>
      {right}
    </View>
  );
}

export const s = StyleSheet.create({
  card: { backgroundColor: colors.card, borderRadius: radius.lg, padding: 14, borderWidth: 1, borderColor: colors.border },
  btn: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingHorizontal: 16, minHeight: 46, borderRadius: radius.md },
  btnBig: { minHeight: 54, borderRadius: radius.lg },
  btnText: { fontSize: 15, fontWeight: '700' },
  label: { fontSize: 14, fontWeight: '700', color: colors.text, marginBottom: 6 },
  inputWrap: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border, borderRadius: radius.md },
  input: { flex: 1, minHeight: 48, paddingHorizontal: 12, fontSize: 16, color: colors.text },
  suffix: { paddingHorizontal: 12, fontSize: 15, fontWeight: '700', color: colors.muted },
  hint: { fontSize: 13, color: colors.muted, marginTop: 4 },
  error: { fontSize: 13, color: colors.danger, marginTop: 4, fontWeight: '600' },
  badge: { alignSelf: 'flex-start', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 2 },
  badgeText: { fontSize: 12, fontWeight: '700' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24, gap: 6 },
  emptyTitle: { fontSize: 17, fontWeight: '700', color: colors.text, marginTop: 8 },
  notice: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: radius.md },
  noticeText: { flex: 1, fontSize: 14, fontWeight: '600' },
  stepper: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderWidth: 1, borderColor: colors.border, borderRadius: radius.md, height: 46 },
  stepBtn: { width: 40, height: '100%', alignItems: 'center', justifyContent: 'center' },
  stepInput: { flex: 1, minWidth: 30, textAlign: 'center', fontSize: 17, fontWeight: '700', color: colors.text, paddingVertical: 0 },
  stepSuffix: { fontSize: 12, color: colors.muted, maxWidth: 70 },
  sectionRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 4 },
  section: { fontSize: 13, fontWeight: '800', color: colors.muted, textTransform: 'uppercase', letterSpacing: 0.5 },
});
