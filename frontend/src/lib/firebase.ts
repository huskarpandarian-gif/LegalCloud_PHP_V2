import { initializeApp, getApps, getApp } from 'firebase/app';
import { getAuth, GoogleAuthProvider, signInWithPopup, signOut } from 'firebase/auth';
import firebaseConfig from '../../firebase-applet-config.json';

const app = getApps().length ? getApp() : initializeApp(firebaseConfig);
export const auth = getAuth(app);
export const googleAuthProvider = new GoogleAuthProvider();

const authMessages: Record<string,string> = {
  'auth/popup-closed-by-user': 'Se cerró la ventana de Google. Puedes volver a intentarlo.',
  'auth/cancelled-popup-request': 'Ya hay otro intento de acceso con Google.',
  'auth/popup-blocked': 'Permite las ventanas emergentes para continuar con Google.',
  'auth/network-request-failed': 'Comprueba tu conexión y vuelve a intentarlo.',
  'auth/too-many-requests': 'Espera unos minutos y vuelve a intentarlo.',
  'auth/unauthorized-domain': 'El acceso con Google no está habilitado en este sitio.'
};
export async function signInWithGoogle() {
  try { return await signInWithPopup(auth, googleAuthProvider); }
  catch (error) {
    throw new Error(authMessages[(error as {code?:string})?.code || ''] || 'No se pudo confirmar tu cuenta de Google. Inténtalo de nuevo.');
  }
}
export const logOutFirebase = () => signOut(auth);

export async function getFirebaseIdToken(): Promise<string | null> {
  await auth.authStateReady();
  const user = auth.currentUser;
  if (!user) return null;
  return user.getIdToken();
}
