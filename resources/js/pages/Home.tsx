import { Layout } from '../components/Layout';
import { kindNames } from '../lib/format';

/** Cuadros de la portada: una cuenta de 12 que se va llenando (la única animación de la página). */
const demo = ['paid', 'paid', 'paid', 'held', 'paid', 'open', 'paid', 'paid', 'open', 'paid', 'held', 'open'];

const cases: { kind: keyof typeof kindNames; number: number; example: string }[] = [
  { kind: 'split', number: 16, example: 'La cena de 8: cada quien escanea y paga lo suyo; la mesa ve quién falta.' },
  { kind: 'gift', number: 17, example: 'El regalo de la maestra: aportas lo que quieras y dejas un mensaje.' },
  { kind: 'workshop', number: 18, example: 'Taller de cerámica, 12 lugares: es tuyo cuando el banco confirma.' },
  { kind: 'invoices', number: 19, example: 'Tus clientes pagan su factura con su referencia y el saldo se cuadra solo.' },
  { kind: 'meals', number: 20, example: 'Invitas comidas en la fonda; el mostrador solo sirve las ya pagadas.' },
];

export function Home() {
  return (
    <Layout>
      <section className="hero" aria-labelledby="hero-title">
        <div className="hero-grid" aria-hidden="true">
          {demo.map((state, i) => (
            <span key={i} className={`cell cell-${state}`} style={{ animationDelay: `${i * 90}ms` }} />
          ))}
        </div>
        <div>
          <h1 id="hero-title">Cada lugar es de alguien cuando su pago llega.</h1>
          <p className="lede">
            Cuadra reparte una cuenta, junta un regalo, vende los lugares de un taller, cobra facturas o reparte comidas
            invitadas. Se paga con CoDi desde la app del banco o con tarjeta, el servidor confirma con el banco y nadie cobra dos veces.
          </p>
          <p>
            <a className="button primary" href="/organizar">
              Abrir una bolsa
            </a>
          </p>
        </div>
      </section>
      <section aria-labelledby="cases-title" className="cases">
        <h2 id="cases-title">Cinco formas de cuadrar</h2>
        <ul>
          {cases.map((c) => (
            <li key={c.kind}>
              <h3>{kindNames[c.kind].name}</h3>
              <p>{c.example}</p>
            </li>
          ))}
        </ul>
      </section>
    </Layout>
  );
}
