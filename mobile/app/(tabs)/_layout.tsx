import { SymbolView, type SymbolViewProps } from 'expo-symbols';
import { Tabs } from 'expo-router';
import type { ColorValue } from 'react-native';

import { Brand } from '@/constants/Colors';
import { Fonts } from '@/constants/Fonts';
import { useClientOnlyValue } from '@/components/useClientOnlyValue';

function TabIcon({ name, color }: { name: SymbolViewProps['name']; color: ColorValue }) {
  return <SymbolView name={name} tintColor={String(color)} size={26} />;
}

export default function TabLayout() {
  return (
    <Tabs
      screenOptions={{
        tabBarActiveTintColor: Brand.red,
        tabBarInactiveTintColor: '#9CA3AF',
        headerShown: useClientOnlyValue(false, true),
        headerTitleStyle: { fontFamily: Fonts.display, fontWeight: '400', letterSpacing: 2 },
        tabBarLabelStyle: { fontFamily: Fonts.body },
      }}>
      <Tabs.Screen
        name="index"
        options={{
          title: 'Scan',
          headerShown: false,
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
    </Tabs>
  );
}
