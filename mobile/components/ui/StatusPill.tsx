import { Pressable } from 'react-native';

import { Pill, type PillTone } from '@/components/ui/Pill';
import type { TtmStatus } from '@/lib/api/types';

export const STATUS_LABELS: Record<TtmStatus, string> = {
  unsigned: 'Unsigned',
  sent: 'In the Mail',
  signed: 'Autographed',
  rts: 'Return to Sender',
};

const STATUS_TONES: Record<TtmStatus, PillTone> = {
  unsigned: 'neutral',
  sent: 'amber',
  signed: 'green',
  rts: 'red',
};

export function StatusPill({ status, onPress }: { status: TtmStatus; onPress?: () => void }) {
  const pill = <Pill label={STATUS_LABELS[status]} tone={STATUS_TONES[status]} />;

  if (!onPress) {
    return pill;
  }

  return (
    <Pressable accessibilityRole="button" accessibilityHint="Moves the card to the next TTM status" onPress={onPress}>
      {pill}
    </Pressable>
  );
}
