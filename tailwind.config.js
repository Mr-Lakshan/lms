import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/View/Resources/**/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Badge colours defined in models (e.g. Announcement::audience_color)
        './app/Models/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Primary Brand Colors
                primary: {
                    50: '#F9F5F3',
                    100: '#F1E8E3',
                    200: '#E3D1C7',
                    300: '#D5BAAB',
                    400: '#C7A38F',
                    500: '#B08470',  // Tan
                    600: '#7E513B',  // Rich Brown (Main)
                    700: '#6A4532',
                    800: '#563929',
                    900: '#421D20',
                    950: '#2D1810',
                },
                mahogany: {
                    50: '#FBF5F4',
                    100: '#F6E8E6',
                    200: '#EDD1CD',
                    300: '#E4BAB4',
                    400: '#DBA39B',
                    500: '#D28C82',
                    600: '#C97569',
                    700: '#A85E50',
                    800: '#874737',
                    900: '#663028',
                    950: '#521C14',  // Deep Mahogany
                },
                cream: {
                    50: '#FFFFFF',
                    100: '#F9F7F5',
                    200: '#F3EEE9',
                    300: '#EDE5DD',
                    400: '#E7DCD1',
                    500: '#DFD4CF',  // Cream (Main)
                    600: '#D2C1B8',
                    700: '#C5AEA1',
                    800: '#B89B8A',
                    900: '#AB8873',
                },
            },
        },
    },

    plugins: [forms],
};