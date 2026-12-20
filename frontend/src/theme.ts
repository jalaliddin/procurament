import { createTheme, type MantineColorsTuple } from '@mantine/core';

// Minimal, professional korporativ palitra
const brand: MantineColorsTuple = [
  '#eaf1fb', '#d3e0f3', '#a6c0e6', '#759eda', '#4d82cf', '#3570c9', '#2866c7', '#1c55b0', '#144b9e', '#003f8c',
];

export const theme = createTheme({
  primaryColor: 'brand',
  colors: { brand },
  defaultRadius: 'sm',
  fontFamily: 'Inter, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
  headings: { fontFamily: 'Inter, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif', fontWeight: '600' },
  components: {
    Button: { defaultProps: { size: 'sm' } },
    TextInput: { defaultProps: { size: 'sm' } },
    Select: { defaultProps: { size: 'sm', allowDeselect: false, checkIconPosition: 'right' } },
    // Kartalar chegarasiz, yengil soyali (sahifa foni --app-surface)
    Paper: { defaultProps: { withBorder: false, shadow: 'xs', radius: 'lg' } },
    Card: { defaultProps: { withBorder: false, shadow: 'xs', radius: 'lg' } },
    Modal: { defaultProps: { centered: true, overlayProps: { backgroundOpacity: 0.4 } } },
    Badge: { defaultProps: { variant: 'light', radius: 'sm' } },
  },
});
