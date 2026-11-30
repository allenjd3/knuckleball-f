import { SymbolView } from 'expo-symbols';
import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';

import { Text, TextInput } from '@/components/ui/Text';
import { Brand } from '@/constants/Colors';
import type { Offer, OfferAction } from '@/lib/api/types';

const STATUS_COLORS: Record<Offer['status'], { background: string; text: string; label: string }> = {
  pending: { background: '#FEF3C7', text: '#92400E', label: 'Pending' },
  accepted: { background: '#DBEAFE', text: '#1E40AF', label: 'Accepted' },
  declined: { background: '#F3F4F6', text: '#4B5563', label: 'Declined' },
  withdrawn: { background: '#F3F4F6', text: '#4B5563', label: 'Withdrawn' },
  completed: { background: '#DCFCE7', text: '#166534', label: 'Completed' },
};

export function OfferCard({
  offer,
  otherName,
  onRespond,
  onReview,
}: {
  offer: Offer;
  otherName: string;
  onRespond: (offer: Offer, action: OfferAction) => void;
  onReview: (offer: Offer, rating: number, comment: string) => void;
}) {
  const status = STATUS_COLORS[offer.status];
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');

  return (
    <View style={styles.card}>
      <View style={styles.header}>
        <Text style={styles.kicker}>
          {offer.from_me ? 'Your' : `${offer.from?.name ?? otherName}'s`} {offer.type} offer
        </Text>
        <Text style={[styles.status, { backgroundColor: status.background, color: status.text }]}>{status.label}</Text>
      </View>
      <Text style={styles.summary}>{offer.summary}</Text>

      <View style={styles.actions}>
        {offer.status === 'pending' && offer.to_me && (
          <>
            <ActionButton label="Accept" tone="success" onPress={() => onRespond(offer, 'accept')} />
            <ActionButton label="Decline" onPress={() => onRespond(offer, 'decline')} />
          </>
        )}
        {offer.status === 'pending' && offer.from_me && <ActionButton label="Withdraw" onPress={() => onRespond(offer, 'withdraw')} />}
        {offer.status === 'accepted' && offer.to_me && (
          <>
            <Text style={styles.hint}>Agree shipping details below, then mark it shipped once the card is in the mail.</Text>
            <ActionButton label="Mark as shipped" tone="brand" onPress={() => onRespond(offer, 'complete')} />
          </>
        )}
        {offer.status === 'accepted' && offer.from_me && (
          <Text style={styles.hint}>Accepted. Share your shipping address below; the seller will mark it shipped.</Text>
        )}
      </View>

      {offer.status === 'completed' &&
        (offer.my_review ? (
          <Text style={styles.hint}>You rated this deal {offer.my_review.rating}/5.</Text>
        ) : (
          <View style={styles.review}>
            <Text style={styles.reviewTitle}>How did it go with {otherName}?</Text>
            <View style={styles.stars} accessibilityRole="radiogroup">
              {[1, 2, 3, 4, 5].map((stars) => (
                <Pressable
                  key={stars}
                  accessibilityRole="radio"
                  accessibilityState={{ checked: rating === stars }}
                  accessibilityLabel={`${stars} out of 5`}
                  onPress={() => setRating(stars)}>
                  <SymbolView
                    name={{ ios: rating >= stars ? 'star.fill' : 'star', android: 'star', web: 'star' }}
                    tintColor={rating >= stars ? '#FBBF24' : '#D1D5DB'}
                    size={26}
                  />
                </Pressable>
              ))}
            </View>
            <TextInput style={styles.input} value={comment} onChangeText={setComment} placeholder="Optional comment" maxLength={500} />
            <ActionButton label="Leave review" tone="brand" disabled={rating === 0} onPress={() => onReview(offer, rating, comment)} />
          </View>
        ))}
    </View>
  );
}

function ActionButton({
  label,
  tone = 'neutral',
  disabled = false,
  onPress,
}: {
  label: string;
  tone?: 'neutral' | 'success' | 'brand';
  disabled?: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      disabled={disabled}
      onPress={onPress}
      style={[styles.button, tone === 'success' && styles.buttonSuccess, tone === 'brand' && styles.buttonBrand, disabled && styles.buttonDisabled]}>
      <Text style={[styles.buttonText, tone !== 'neutral' && styles.buttonTextLight]}>{label}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: Brand.surface, borderWidth: 1, borderColor: Brand.border, borderRadius: 12, padding: 14, marginVertical: 6 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  kicker: { fontSize: 11, fontWeight: '600', color: Brand.muted, letterSpacing: 1.2, textTransform: 'uppercase' },
  status: { fontSize: 11, fontWeight: '700', paddingHorizontal: 8, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  summary: { fontSize: 17, fontWeight: '700', color: Brand.ink, marginTop: 4 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 },
  hint: { fontSize: 12, color: Brand.muted, width: '100%' },
  button: { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 8, borderWidth: 1, borderColor: '#D1D5DB', backgroundColor: Brand.surface },
  buttonSuccess: { backgroundColor: '#16A34A', borderColor: '#16A34A' },
  buttonBrand: { backgroundColor: Brand.red, borderColor: Brand.red },
  buttonDisabled: { opacity: 0.5 },
  buttonText: { fontSize: 13, fontWeight: '600', color: Brand.ink },
  buttonTextLight: { color: '#fff' },
  review: { marginTop: 12, paddingTop: 12, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: Brand.border, gap: 8 },
  reviewTitle: { fontSize: 13, fontWeight: '600', color: Brand.ink },
  stars: { flexDirection: 'row', gap: 4 },
  input: { borderWidth: 1, borderColor: Brand.border, borderRadius: 8, paddingHorizontal: 10, paddingVertical: 8, fontSize: 14, color: Brand.ink },
});
