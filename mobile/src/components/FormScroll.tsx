import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import {
  Dimensions, Keyboard, Platform, ScrollView, TextInput, type ScrollViewInstance,
  type NativeScrollEvent, type NativeSyntheticEvent, type ScrollViewProps,
} from 'react-native';

/**
 * Hauteur du clavier affiché (0 s'il est fermé).
 */
export function useKeyboardHeight(): number {
  const [h, setH] = useState(0);
  useEffect(() => {
    const show = Keyboard.addListener(Platform.OS === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow', e => setH(e.endCoordinates.height));
    const hide = Keyboard.addListener(Platform.OS === 'ios' ? 'keyboardWillHide' : 'keyboardDidHide', () => setH(0));
    return () => { show.remove(); hide.remove(); };
  }, []);
  return h;
}

const EnsureCtx = createContext<() => void>(() => {});
/** Appelé par les champs à leur activation : fait défiler pour que le champ reste visible. */
export const useEnsureVisible = () => useContext(EnsureCtx);

/**
 * Zone défilante des formulaires : quand on touche un champ, la page défile pour que le champ
 * soit juste au-dessus du clavier (jamais caché dessous), sur Android comme sur iPhone.
 */
export function FormScroll({ children, contentContainerStyle, ...rest }: ScrollViewProps & { children: ReactNode }) {
  const ref = useRef<ScrollViewInstance>(null);
  const offset = useRef(0);
  const kbRef = useRef(0);
  const [kb, setKb] = useState(0);

  const ensure = useCallback(() => {
    // Laisse le clavier s'ouvrir et la mise en page se faire
    setTimeout(() => {
      const input = TextInput.State.currentlyFocusedInput?.() as any;
      if (!input?.measureInWindow || !ref.current) return;
      input.measureInWindow((_x: number, y: number, _w: number, h: number) => {
        const screenH = Dimensions.get('window').height;
        const keyboard = kbRef.current;
        const visibleBottom = screenH - keyboard - 24;   // marge au-dessus du clavier
        const visibleTop = 90;                            // sous l'en-tête
        if (y + h > visibleBottom) {
          ref.current?.scrollTo({ y: offset.current + (y + h - visibleBottom), animated: true });
        } else if (y < visibleTop) {
          ref.current?.scrollTo({ y: Math.max(0, offset.current - (visibleTop - y)), animated: true });
        }
      });
    }, Platform.OS === 'ios' ? 60 : 120);
  }, []);

  useEffect(() => {
    const show = Keyboard.addListener(Platform.OS === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow', e => {
      kbRef.current = e.endCoordinates.height;
      setKb(e.endCoordinates.height);
      ensure();
    });
    const hide = Keyboard.addListener(Platform.OS === 'ios' ? 'keyboardWillHide' : 'keyboardDidHide', () => {
      kbRef.current = 0;
      setKb(0);
    });
    return () => { show.remove(); hide.remove(); };
  }, [ensure]);

  const onScroll = (e: NativeSyntheticEvent<NativeScrollEvent>) => {
    offset.current = e.nativeEvent.contentOffset.y;
    rest.onScroll?.(e);
  };

  return (
    <EnsureCtx.Provider value={ensure}>
      <ScrollView
        ref={ref}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="none"
        scrollEventThrottle={16}
        {...rest}
        onScroll={onScroll}
        contentContainerStyle={[{ padding: 16, gap: 12 }, contentContainerStyle, { paddingBottom: kb + 40 }]}
      >
        {children}
      </ScrollView>
    </EnsureCtx.Provider>
  );
}
