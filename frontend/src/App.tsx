import Container from 'react-bootstrap/Container'
import Navbar from 'react-bootstrap/Navbar'

function App() {
  return (
    <>
      <Navbar bg="dark" data-bs-theme="dark">
        <Container>
          <Navbar.Brand>ReceiptLens</Navbar.Brand>
        </Container>
      </Navbar>
      <Container className="py-4">
        <p className="text-muted">Scaffolding iniziale: interfaccia non ancora implementata.</p>
      </Container>
    </>
  )
}

export default App
