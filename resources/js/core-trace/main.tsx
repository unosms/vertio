import { createRoot } from 'react-dom/client';
import App from './App';
import './styles.css';

const rootEl = document.getElementById('core-trace-root');
if (rootEl) {
    createRoot(rootEl).render(<App />);
}
