import { createRoot } from 'react-dom/client';
import '@fontsource/jetbrains-mono/latin-400.css';
import '@fontsource/jetbrains-mono/latin-600.css';
import '@fontsource/jetbrains-mono/latin-700.css';
import App from './App.jsx';
import '../css/app.css';

const root = document.getElementById('cloudview-root');

if (root) {
    createRoot(root).render(<App />);
}
