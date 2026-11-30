import { SymbolView, type SymbolViewProps } from 'expo-symbols';
import { Tabs } from 'expo-router';
import type { ColorValue } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useClientOnlyValue } from '@/components/useClientOnlyValue';
import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';

const TAB_BAR_HEIGHT = 80;
const TAB_BAR_GAP = 12;
const TAB_BAR_SIDE_GAP = 16;

function TabIcon({ name, color }: { name: SymbolViewProps['name']; color: ColorValue }) {
  return <SymbolView name={name} tintColor={String(color)} size={26} weight="semibold" />;
}

/**
 * Floating red tab bar, inset from the screen edges.
 */
export default function TabLayout() {
  const insets = useSafeAreaInsets();
  const bottom = Math.max(insets.bottom, TAB_BAR_GAP);
  const reservedSpace = TAB_BAR_HEIGHT + bottom + 8;

  return (
    <Tabs
      screenOptions={{
        tabBarActiveTintColor: '#fff',
        tabBarInactiveTintColor: 'rgba(255,255,255,0.78)',
        tabBarStyle: {
          position: 'absolute',
          // The tab bar sets start/end to 0, which would override left/right.
          start: TAB_BAR_SIDE_GAP,
          end: TAB_BAR_SIDE_GAP,
          paddingHorizontal: 8,
          bottom,
          height: TAB_BAR_HEIGHT,
          paddingTop: 10,
          paddingBottom: 12,
          borderRadius: 24,
          borderTopWidth: 0,
          backgroundColor: Brand.red,
          shadowColor: '#000',
          shadowOpacity: 0.2,
          shadowRadius: 12,
          shadowOffset: { width: 0, height: 6 },
          elevation: 10,
        },
        tabBarLabelStyle: { fontFamily: Fonts.bodyBold, fontSize: 11, lineHeight: 18, fontWeight: '700', letterSpacing: 0 },
        tabBarItemStyle: { height: TAB_BAR_HEIGHT - 22, justifyContent: 'center', paddingHorizontal: 0 },
        tabBarIconStyle: { marginBottom: 2 },
        sceneStyle: { paddingBottom: reservedSpace, backgroundColor: Brand.canvas },
        headerShown: useClientOnlyValue(false, true),
        headerTitleStyle: { fontFamily: Fonts.display, fontWeight: '400', letterSpacing: 2 },
      }}>
      <Tabs.Screen
        name="index"
        options={{
          title: 'Scan',
          headerShown: false,
          sceneStyle: { paddingBottom: reservedSpace, backgroundColor: '#000' },
          tabBarIcon: ({ color }) => (
            <TabIcon color={color} name={{ ios: 'camera.viewfinder', android: 'photo_camera', web: 'photo_camera' }} />
          ),
        }}
      />
      <Tabs.Screen
        name="trends"
        options={{
          title: 'Trends',
          tabBarIcon: ({ color }) => (
            <TabIcon color={color} name={{ ios: 'flame', android: 'local_fire_department', web: 'local_fire_department' }} />
          ),
        }}
      />
      <Tabs.Screen
        name="collection"
        options={{
          title: 'Collection',
          tabBarIcon: ({ color }) => (
            <TabIcon color={color} name={{ ios: 'square.stack.3d.up', android: 'style', web: 'style' }} />
          ),
        }}
      />
      <Tabs.Screen
        name="profile"
        options={{
          title: 'Profile',
          tabBarIcon: ({ color }) => (
            <TabIcon color={color} name={{ ios: 'person.crop.circle', android: 'account_circle', web: 'account_circle' }} />
          ),
        }}
      />
      <Tabs.Screen
        name="more"
        options={{
          title: 'More',
          headerShown: false,
          tabBarIcon: ({ color }) => <TabIcon color={color} name={{ ios: 'line.3.horizontal', android: 'menu', web: 'menu' }} />,
        }}
      />
    </Tabs>
  );
}
