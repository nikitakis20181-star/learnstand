import java.util.List;

// Общий интерфейс: Main работает с любой платформой одинаково.
public interface Lms {
    String getName();
    List<String> getCourses() throws LmsException;
}
