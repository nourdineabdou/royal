import { Stack } from 'expo-router';
import { ComingSoon } from '@/components/ComingSoon';
import { colors } from '@/lib/theme';

export default function Accounting() {
  return (
    <>
      <Stack.Screen options={{ title: 'Comptabilité', headerStyle: { backgroundColor: colors.accounting } }} />
      <ComingSoon icon="calculator" color={colors.accounting} title="Comptabilité" webPath="/modules/accounting/dashboard"
        items={['Tableau de bord', 'Journal et grand livre', 'Factures et soldes fournisseurs', 'Soldes clients', 'Sessions de caisse']} />
    </>
  );
}
